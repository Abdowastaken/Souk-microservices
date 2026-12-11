# SOUK — Plateforme de vente en gros de fruits et légumes

Document de référence pour toute personne (humaine ou agent) qui travaille sur ce dépôt.
Lire ce fichier **avant** d'écrire du code. Le schéma de référence est `bd.sql` à la racine :
il fait foi pour les noms de tables, de colonnes, d'énumérations, d'index et de contraintes.

---

## 1. Architecture

Monorepo, 5 microservices Laravel 12 (PHP 8.3) indépendants, une base MySQL 8.0 par service,
un frontend React unique, Nginx comme API Gateway, RabbitMQ pour l'asynchrone.

| Service         | Préfixe HTTP       | Base de données   | Domaine métier                                      |
| --------------- | ------------------ | ----------------- | --------------------------------------------------- |
| `auth-users`    | `/api/auth/*`      | `utilisateurs_db` | comptes, rôles, fournisseurs, réinitialisation mdp  |
| `marche`        | `/api/marche/*`    | `marche_db`       | marchés, abonnements, boutiques, loyers             |
| `catalogue`     | `/api/catalogue/*` | `catalogue_db`    | produits, offres, réservations, blocages fournisseurs |
| `commandes`     | `/api/commandes/*` | `commandes_db`    | commandes, livraisons, paiements, litiges, strikes  |
| `stock-ventes`  | `/api/stock/*`     | `stock_ventes_db` | stocks marchands, ventes de détail, mouvements      |

### Règles d'architecture (non négociables)

1. **Une base par service, aucun accès croisé.** Un service ne lit et n'écrit que dans sa
   propre base. Interdiction de créer un second `DB_CONNECTION` vers la base d'un autre service.
2. **ZÉRO clé étrangère entre bases.** Une colonne qui référence une entité d'un autre service
   est un simple `BIGINT UNSIGNED` (ex. `marche_id`, `fournisseur_id`, `produit_id`).
   Les seules FK autorisées sont **intra-base** (elles sont déjà définies dans `bd.sql`).
3. **Les données dont on a besoin localement sont copiées**, jamais jointes à distance :
   `commandes.lignes_commande.produit_nom`, `stock_ventes_db.stocks.produit_nom`,
   `commandes.marche_id` figé à la création, etc. Une copie peut vieillir : c'est assumé.
4. **Pas de transaction distribuée.** La cohérence inter-services est obtenue par événements
   RabbitMQ + idempotence (voir §2).
5. **Le schéma est la propriété de `database/liquibase`.** Aucune migration Laravel
   (`database/migrations`) ne doit être créée ni exécutée. Voir §3.6.
6. **Les services sont stateless** (hors fichiers de log et compteurs de métriques locaux).
   Sessions, cache et queues ne reposent pas sur des tables métier. Aucun état en mémoire
   partagé entre requêtes.
7. **Le frontend ne parle qu'à la gateway** (`/api/...`), jamais directement à un service.
8. **Chaque service expose `GET /health`** (liveness, sans I/O) et `GET /api/<préfixe>/health`
   (même réponse via la gateway). Les healthchecks Docker s'appuient dessus.

### Nommage technique

- Dossiers/services : `kebab-case` (`stock-ventes`).
- Bases de données : `snake_case` + suffixe `_db`.
- Tables, colonnes, index, contraintes : `snake_case` **français**, identiques à `bd.sql`.
- Conteneurs Docker : `souk-<service>`.

---

## 2. Communication entre services

### 2.1 REST synchrone — uniquement pour un besoin immédiat

Autorisé pour :

- vérifier un droit ou un statut **avant** d'agir (ex. fournisseur suspendu, marché actif) ;
- **réserver du stock** de façon atomique avant d'accepter une commande ;
- résoudre une identité à la volée (login, introspection de jeton).

Règles :

- Appels serveur à serveur **uniquement** via les URLs internes Docker
  (`http://auth-users:8000`, `http://catalogue:8000`, ...), jamais via la gateway publique.
- Timeout court (2–3 s), retries limités aux opérations idempotentes, échec explicite :
  on ne masque jamais une indisponibilité par une valeur par défaut métier.
- Toute réponse d'erreur est normalisée : `{"erreur": "...", "code": "..."}`.
- Routes internes préfixées par `/interne/` et protégées par un jeton de service
  (`SERVICE_TOKEN`), jamais exposées par la gateway.
- Pas d'appel en cascade profond (A → B → C). Le service appelant orchestre, ou un événement
  prend le relais.

### 2.2 RabbitMQ asynchrone — pour la cohérence à terme

- Exchange topic durable : `souk.events` ; queues durables par service consommateur ;
  dead-letter exchange `souk.events.dlq` ; publisher confirms activés.
- Nom des routings keys : `<entite>.<action_au_passe>` en français, ex.
  `commande.acceptee`, `commande.refusee`, `commande.receptionnee`, `paiement.enregistre`,
  `offre.epuisee`, `fournisseur.suspendu`, `stock.receptionne`.
- Enveloppe de message (contrat stable) :

```json
{
  "evenement_id": "uuid-v4",
  "type": "commande.acceptee",
  "survenu_le": "2026-01-31T10:42:00+01:00",
  "correlation_id": "uuid-v4",
  "payload": {}
}
```

- **Idempotence obligatoire** : chaque consommateur insère `evenement_id` dans sa table
  `evenements_traites` dans la même transaction que l'effet métier. Si la clé existe,
  le message est ignoré (acquitté) et l'événement n'est pas rejoué.
  Ces tables existent déjà dans `catalogue_db` et `stock_ventes_db` (voir `bd.sql`).
  Quand un autre service commencera à consommer des événements, sa table sera ajoutée
  par un nouveau changeset, sans modifier les changesets déjà appliqués.
- Le traitement est **at-least-once** : tous les handlers doivent être rejouables.
- Un événement publié ne doit dépendre d'aucune lecture d'une autre base ; son `payload`
  embarque les données nécessaires.
- Événements attendus (Phase 1 : contrat seulement, implémentation plus tard) :

| Événement              | Producteur  | Consommateurs principaux        |
| ---------------------- | ----------- | ------------------------------- |
| `commande.creee`       | commandes   | catalogue, stock-ventes         |
| `commande.acceptee`    | commandes   | catalogue, stock-ventes         |
| `commande.refusee`     | commandes   | catalogue                       |
| `commande.receptionnee`| commandes   | stock-ventes, catalogue         |
| `paiement.enregistre`  | commandes   | marche (loyers), stock-ventes   |
| `fournisseur.suspendu` | commandes   | catalogue, auth-users           |
| `strike.enregistre`    | commandes   | catalogue, auth-users           |
| `boutique.attribuee`   | marche      | auth-users, stock-ventes        |

---

## 3. Conventions de code

### 3.1 Langue du domaine

- Tous les termes métier sont **en français** et reprennent `bd.sql` : `commande`,
  `fournisseur`, `marche`, `boutique`, `offre`, `reservation`, `quantite_kg`, `prix_kg`,
  `montant_total`, `statut_paiement`, `tolerance_poids_pct`, `strike`, `suspension`…
- Les payloads JSON exposent les mêmes clés françaises que la base (`id`, `nom`, `prenom`,
  `quantite_disponible_kg`, `erreur`). Pas de traduction silencieuse côté API.
- Classes PHP et tables Eloquent : nom français au singulier (`Commande`, `LigneCommande`,
  `MouvementStock`, `EvenementTraite`), relations nommées en français
  (`commande()`, `fournisseur()`, `lignes()`).
- Les libellés d'interface sont en français, avec les accents. Aucun texte en dur dans un
  composant de présentation : les libellés partagés vivent dans `src/i18n`/constantes.
- Les identifiants techniques (`controller`, `middleware`, `event`, `listener`) restent en
  anglais Laravel standard.

### 3.2 Types et précision

- Quantités en kg : `DECIMAL(10,3)` — en PHP, `string`/`decimal`, jamais `float`.
- Montants : `DECIMAL(12,2)` — calculs monétaires via `bcmath`, arrondi explicite.
- IDs `BIGINT UNSIGNED` ; en JSON, les IDs sont sérialisés **en chaîne** pour éviter la
  perte de précision JavaScript au-delà de `Number.MAX_SAFE_INTEGER`.
- Dates métier (`date_naissance`, `mois`, `date_paiement`) : `DATE`, sans heure.
- Fuseau applicatif : `Africa/Casablanca` ; en base, `TIMESTAMP` en UTC.

### 3.3 Structure des services Laravel

```
services/<service>/
├── app/
│   ├── Http/Controllers/       # contrôleurs fins, un cas d'usage par action
│   ├── Models/                 # modèles Eloquent français
│   ├── Enums/                  # enums PHP backed par les valeurs du schéma
│   ├── Services/               # logique métier réutilisable
│   ├── Events/ Listeners/      # publication / consommation RabbitMQ
│   └── Support/                # helpers (bcmath, UUID, idempotence)
├── routes/api.php              # préfixe propre au service + /health
├── config/rabbitmq.php         # paramètres de connexion (env)
└── tests/
```

- Valider les entrées avec des FormRequests ; les règles utilisent les noms français.
- Un contrôleur ne contient ni requête SQL brute ni appel HTTP sortant direct :
  passer par `app/Services`.
- Toute route métier (hors `/health`) exige une authentification et une autorisation
  explicites. Rien n'est public par défaut.
- Migrations Laravel : **interdites** (dossier `database/migrations` vide en permanence).

### 3.4 Base de données / Liquibase

- Tout changement de schéma = un nouveau fichier SQL dans
  `database/liquibase/changelogs/<base>/` + son `include` dans le master
  `database/liquibase/master-<base>.xml`.
- Les changesets déjà appliqués sont **immuables**. On ne modifie jamais un fichier existant :
  on ajoute un changeset correctif.
- Les noms de tables/colonnes/contraintes doivent être **strictement** ceux de `bd.sql`.
- Les FK inter-bases sont interdites, y compris en Liquibase. Relire §1.
- MySQL 8.0.16+ est requis (contraintes `CHECK` réellement appliquées).

### 3.5 Frontend — séparation stricte logique / UI

```
frontend/src/
├── api/         # SEULE couche autorisée à utiliser fetch/axios (endpoints typés)
├── hooks/       # état, chargement, cache, orchestration (useRequete, useAction)
├── config/      # chemins et règles d'accès (accueil par rôle)
├── context/     # AuthContext : utilisateur, jeton, actions d'authentification
├── types/       # types partagés, miroir des payloads français
├── pages/       # écrans routés ; composent hooks + components, sans logique réseau
├── components/  # présentation pure : props in, JSX out, aucun fetch
├── styles/      # tokens Tailwind, classes partagées
└── i18n/        # libellés français centralisés
```

- `src/components` et `src/pages` **ne contiennent aucun `fetch`/`axios`** ni URL d'API.
- Un composant reçoit des données déjà chargées et des callbacks ; il ne sait pas d'où
  elles viennent. Objectif : pouvoir changer le thème ou la mise en page sans toucher à
  `src/api` / `src/hooks`, et inversement.
- Les hooks exposent un état explicite (`chargement`, `donnees`, `erreur`) et gèrent
  l'annulation (`AbortController`).
- Le client HTTP lit `VITE_API_URL` (défaut : `/api`, résolu par la gateway).
- Tailwind : classes utilitaires uniquement, pas de styles inline ; les couleurs et
  espacements récurrents sont des tokens dans `src/styles`.

### 3.6 Ce qu'il ne faut pas faire

- ❌ Ajouter une clé étrangère `marche_id → marche_db.marches` : la base distante n'existe
  pas d'un point de vue MySQL. Utiliser un `BIGINT` + validation applicative.
- ❌ `JOIN` entre `commandes_db` et `catalogue_db`.
- ❌ Écrire dans le schéma via `php artisan migrate` ou `Schema::create`.
- ❌ Mettre un `fetch` dans un composant React.
- ❌ Renommer une colonne SQL « pour faire plus anglais ».
- ❌ Publier un événement sans `evenement_id` stable.

---

## 4. Arborescence du dépôt

```
.
├── AGENTS.md
├── bd.sql                         # schéma de référence (source de vérité)
├── docker-compose.yml
├── .env.example                   # variables Compose (copier en .env)
├── docker/php/Dockerfile          # image PHP 8.3 partagée par les 5 services
├── gateway/nginx.conf             # API Gateway (port 8080)
├── database/
│   ├── init/01-databases.sql      # création des 5 bases + utilisateur applicatif
│   └── liquibase/
│       ├── master-<base>.xml      # 1 master par base
│       └── changelogs/<base>/     # changesets SQL ordonnés
├── services/
│   ├── auth-users/  marche/  catalogue/  commandes/  stock-ventes/
├── frontend/                      # Vite + React + TS + Tailwind (+ Dockerfile de production)
└── infra/
    ├── monitoring/                # prometheus.yml, provisioning Grafana, dashboard, rabbitmq.conf
    ├── Jenkinsfile                # pipeline CI/CD
    ├── k8s/                       # manifestes Kubernetes (namespace, bases, services, gateway, ingress)
    ├── argocd/application.yaml    # Application GitOps
    └── liquibase/Dockerfile       # image Liquibase embarquée (Job K8s)
```

---

## 5. Commandes standard

### 5.1 Prérequis

Docker 24+, Docker Compose v2, et (hors Docker) PHP 8.3 + Composer 2 pour les outils locaux.

```bash
cp .env.example .env        # Windows : copy .env.example .env
```

Variables ajoutées en Phase 2 (déjà présentes dans `.env.example`) : `JWT_SECRET` (valeur
**identique** pour les 5 services, sinon les jetons émis par `auth-users` sont rejetés),
`JWT_TTL`, `JWT_ALGO`, `INTERNAL_HTTP_TIMEOUT` et `SOUK_EXPOSE_JETON_REINITIALISATION`.

Variables d'observabilité (Phase 5) : `PROMETHEUS_PORT`, `GRAFANA_PORT`,
`GRAFANA_ADMIN_USER`, `GRAFANA_ADMIN_PASSWORD`, `RABBITMQ_PROMETHEUS_PORT`.

### 5.2 Démarrer / arrêter la pile

```bash
docker compose up -d --build          # premier démarrage (MySQL, Liquibase, RabbitMQ, 5 services, gateway, frontend)
docker compose up -d                  # démarrages suivants
docker compose ps                     # état + healthchecks
docker compose logs -f gateway        # logs d'un conteneur
docker compose logs -f auth-users commandes
docker compose down                   # arrêt (conserve les données)
docker compose down -v                # arrêt + suppression des volumes (repart de zéro)
```

Après une modification du code d'un service :

```bash
docker compose build auth-users
docker compose up -d --no-deps --force-recreate auth-users
```

Points d'entrée :

| URL                              | Contenu                                   |
| -------------------------------- | ----------------------------------------- |
| http://localhost:8080            | Frontend (via la gateway)                 |
| http://localhost:8080/api/auth/health | Healthcheck `auth-users`             |
| http://localhost:8080/api/marche/health | Healthcheck `marche`                |
| http://localhost:8080/api/catalogue/health | Healthcheck `catalogue`          |
| http://localhost:8080/api/commandes/health | Healthcheck `commandes`          |
| http://localhost:8080/api/stock/health | Healthcheck `stock-ventes`             |
| http://localhost:8080/healthz    | Santé de la gateway                       |
| http://localhost:8080/api/...    | Toute l'API (préfixes ci-dessus)          |
| http://localhost:15672           | RabbitMQ Management (`souk` / voir `.env`)|
| http://localhost:15692           | Métriques RabbitMQ (Prometheus)           |
| http://localhost:9090            | Prometheus (UI, cibles, requêtes)         |
| http://localhost:3000            | Grafana (`admin` / voir `.env`)           |
| http://localhost:5173            | Vite en direct (HMR)                      |
| localhost:3307                   | MySQL depuis l'hôte                      |

Le consommateur RabbitMQ de `catalogue` tourne dans le conteneur `souk-catalogue-worker`
(`php artisan rabbitmq:consommer`) : queue durable `souk.catalogue.evenements`, routages
`fournisseur.suspendu` / `fournisseur.reactive`, dead-letter exchange `souk.events.dlq`.

Le consommateur RabbitMQ de `stock-ventes` tourne dans `souk-stock-ventes-worker` :
queue durable `souk.stock-ventes.evenements`, routage `commande.receptionnee`, même
dead-letter exchange. Il insère chaque réception dans le stock du marchand de façon
idempotente (`evenements_traites`).

### 5.3 Liquibase

```bash
# Appliquer tous les changelogs (relancer est sans effet : Liquibase est idempotent)
docker compose run --rm liquibase
# Équivalent manuel : boucle sur les 5 bases (voir l'entrée `liquibase` du compose)

# Valider les changelogs sans toucher aux données
docker compose run --rm --entrypoint bash liquibase -c \
  'for db in utilisateurs_db marche_db catalogue_db commandes_db stock_ventes_db; do \
     liquibase --url="jdbc:mariadb://mysql:3306/$db" \
       --username="$DB_USERNAME" --password="$DB_PASSWORD" \
       --search-path=/liquibase/changelog \
       --changelog-file="master-$db.xml" validate; done'

# Historique appliqué pour une base
docker compose exec mysql sh -c \
  'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" utilisateurs_db \
     -e "SELECT id, author, filename, dateexecuted FROM DATABASECHANGELOG ORDER BY orderexecuted;"'

# Contenu d'un changeset (SQL) : database/liquibase/changelogs/<base>/<fichier>.sql
```

Après ajout d'un changeset, `liquibase` doit être relancé — le conteneur d'init ne tourne
qu'au démarrage de la pile (`docker compose run --rm liquibase`).

### 5.4 Tests et qualité

```bash
docker compose exec auth-users php artisan test
docker compose exec commandes php artisan test
docker compose exec --user root auth-users ./vendor/bin/pint --test
docker compose exec --user root auth-users ./vendor/bin/pint
# Un seul test :
docker compose exec catalogue php artisan test --filter=HealthTest
```

Les tests ne doivent jamais nécessiter un état partagé entre services. Les tests qui
touchent la base utilisent une base dédiée ou une transaction annulée.

### 5.5 Frontend

```bash
cd frontend
npm install
npm run dev        # http://localhost:5173
npm run build      # vérification TypeScript + build de production
npm run lint
```

### 5.6 Vérification rapide de la pile

```bash
docker compose ps                                   # tout doit être healthy / exited(0) pour liquibase
curl http://localhost:8080/healthz
curl http://localhost:8080/api/auth/health
docker compose exec mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "SHOW DATABASES"'
docker compose exec mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -N -e "SELECT table_schema, COUNT(*) FROM information_schema.tables GROUP BY table_schema"'
```

### 5.7 Données de démonstration

L'ordre est **obligatoire** : les seeders figent des identifiants inter-services
(`marche_id = 1`, `responsable_id = 2`, `fournisseurs 1 et 2`) et supposent une base vierge.
Après `docker compose down -v` (ou une remise à zéro des trois bases), relancer Liquibase
puis :

```bash
docker compose exec auth-users php artisan db:seed --force   # utilisateurs + fournisseurs
docker compose exec marche     php artisan db:seed --force   # marché 1, boutiques, loyers
docker compose exec catalogue  php artisan db:seed --force   # 6 produits + offres actives
```

| Compte       | Téléphone    | Rôle        | Particularité                       |
| ------------ | ------------ | ----------- | ----------------------------------- |
| Admin        | `0600000001` | `admin`     | valide/refuse les fournisseurs      |
| Responsable  | `0600000002` | `responsable` | marché 1                          |
| Marchand 1/2 | `0600000003` / `0600000004` | `marchand` | marché 1       |
| Fournisseur 1/2 | `0600000005` / `0600000006` | `fournisseur` | validés, ids 1 et 2 |

Mot de passe commun : `MotDePasse123!`. Les seeders sont idempotents.

---

## 6. Périmètre actuel (Phase 5)

### Phase 1 — fondations (fait)

Monorepo, schéma Liquibase des 5 bases, Docker Compose, gateway Nginx, healthchecks,
frontend de démonstration (santé des services), documentation.

### Phase 2 — auth-users, marche, catalogue (fait)

**Authentification stateless.** `auth-users` émet un JWT HS256 (`php-open-source-saver/jwt-auth`)
signé avec `JWT_SECRET`, partagé par les 5 services via Compose. Claims : `sub` (id en chaîne),
`role`, `marche_id` (ou `null`), `statut`. TTL 120 min, pas de blacklist : une suspension prend
effet à la reconnexion suivante. Chaque service vérifie la signature localement
(`middleware jwt`) puis applique `role` et, si besoin, la portée du marché.

**auth-users** (`/api/auth`, `utilisateurs_db`)

| Méthode et chemin | Accès |
| ----------------- | ----- |
| `POST /api/auth/inscription` | public — marchand/responsable exigent `marche_id` ; fournisseur créé `en_attente` |
| `POST /api/auth/connexion` | public — `telephone` ou `email` + `mot_de_passe` |
| `GET /api/auth/moi` | utilisateur authentifié |
| `POST /api/auth/mot-de-passe/oubli` / `reinitialiser` | public (jeton exposé si `SOUK_EXPOSE_JETON_REINITIALISATION`, vrai par défaut quand `APP_DEBUG` est actif) |
| `GET /api/auth/admin/fournisseurs?statut=en_attente` | admin |
| `POST /api/auth/admin/fournisseurs/{id}/valider` / `refuser` | admin (`motif_refus` obligatoire au refus) |
| `GET /api/auth/admin/utilisateurs` | admin |
| `POST /api/auth/admin/responsables` | admin — `marche_id` obligatoire |
| `POST /api/auth/admin/utilisateurs/{id}/suspendre` / `reactiver` | admin — publie `fournisseur.suspendu` / `fournisseur.reactive` |
| `GET /interne/fournisseurs/{id}` et `/interne/fournisseurs/par-utilisateur/{id}` | service (`X-Service-Token`), jamais routé par la gateway |

`cin` est chiffré (cast Eloquent) et doublé d'un `cin_hash` HMAC-SHA256 (`APP_KEY`) pour
l'unicité. Aucun endpoint ne renvoie le CIN en clair.

**marche** (`/api/marche`, `marche_db`)

| Méthode et chemin | Accès |
| ----------------- | ----- |
| `GET/POST /api/marche/marches`, `GET/PUT /api/marche/marches/{id}` | admin (lecture aussi responsable, limité à son marché) |
| `GET /api/marche/marches/{id}/regles` | jeton de service **ou** JWT |
| `PUT /api/marche/marches/{id}/regles` | responsable du marché ou admin |
| `GET/POST /api/marche/marches/{id}/abonnements`, `PUT /api/marche/abonnements/{id}` | admin |
| `GET/POST /api/marche/marches/{id}/boutiques`, `PUT /api/marche/boutiques/{id}` | responsable du marché ou admin |
| `GET /api/marche/marches/{id}/loyers`, `POST .../loyers/generer`, `PUT /api/marche/loyers/{id}` | responsable du marché ou admin |
| `GET /api/marche/loyers/miens?mois=YYYY-MM&statut=…` | marchand — loyers de ses boutiques, `boutique` incluse |

Une boutique affectée à un marchand est `occupee`, sinon `libre`. La génération des loyers est
idempotente par `(boutique_id, mois)` ; un loyer échu non payé passe `en_retard`.

**catalogue** (`/api/catalogue`, `catalogue_db`)

| Méthode et chemin | Accès |
| ----------------- | ----- |
| `GET /api/catalogue/produits` | JWT ; `POST/PUT/DELETE` admin ou responsable |
| `GET /api/catalogue/offres` | public ou JWT — exclut les fournisseurs bloqués pour le `marche_id` du jeton et les blocages globaux (`marche_id IS NULL`) |
| `GET /api/catalogue/offres/miennes`, `POST /api/catalogue/offres`, `PUT /offres/{id}`, `POST /offres/{id}/masquer|publier|retirer` | fournisseur validé (`statut_validation = valide`) |
| `POST /api/catalogue/reservations` | service — `{commande_id, offre_id, quantite_kg, marche_id?}` |
| `POST /api/catalogue/reservations/{commandeId}/liberer` et `GET .../{commandeId}` | service |
| `POST /interne/offres/lot`, `GET /interne/offres/{id}` | service (`X-Service-Token`) — copie `produit_nom` / `prix_kg` pour `commandes` |

La réservation décrémente le stock sous `lockForUpdate`, refuse un fournisseur bloqué, une offre
non active ou un stock insuffisant (`409`), et est idempotente par `(commande_id, offre_id)`.
L'offre passe `epuisee` à zéro ; la libération restitue le stock et réactive l'offre si besoin.

`catalogue` ne lit pas `utilisateurs_db` : il résout le profil fournisseur via l'API interne
d'`auth-users` (`timeout 3 s`, échec explicite en `503`, jamais de valeur par défaut).

**Événements.** `auth-users` publie `fournisseur.suspendu` / `fournisseur.reactive` (exchange
`souk.events`, publisher confirms). Le consommateur de `catalogue` insère `evenement_id` dans
`evenements_traites` dans la même transaction que l'écriture dans `fournisseurs_bloques`
(`insertOrIgnore`), puis acquitte ; un échec part en DLQ. `evenement_id` est porté par l'événement
lui-même, donc stable en cas de republication.

**Tests.** Chaque service a ses tests de fonctionnalité (`DatabaseTransactions` sur sa propre base
Liquibase, `Event::fake()` pour ne pas publier sur RabbitMQ, `Http::fake()` pour `auth-users`).
Aucune migration Laravel n'est créée.

### Phase 3 — commandes et stock-ventes (fait)

**commandes** (`/api/commandes`, `commandes_db`)

| Méthode et chemin | Accès |
| ----------------- | ----- |
| `POST /api/commandes` | marchand — une seule `fournisseur_id`, `produit_nom` et `prix_kg` copiés depuis catalogue, `marche_id` issu du jeton |
| `GET /api/commandes`, `GET /api/commandes/{id}`, `GET /api/commandes/{id}/paiements` | participants (marchand, fournisseur), responsable de son marché, admin |
| `POST /api/commandes/{id}/accepter` / `refuser` | fournisseur propriétaire et validé |
| `POST /api/commandes/{id}/preparer` / `expedier` / `prete` / `livrer` | fournisseur — tunnel logistique selon `mode_livraison` |
| `POST /api/commandes/{id}/reception` | marchand propriétaire, après `livree` |
| `POST /api/commandes/{id}/paiements` | marchand propriétaire — paiement partiel ou total |
| `POST /api/commandes/{id}/annuler` | marchand avant acceptation ; fournisseur après acceptation |
| `GET /api/commandes/reclamations` | fournisseur (ses commandes), responsable (son marché), admin |
| `POST /api/commandes/reclamations/{id}/repondre` | fournisseur — `accepte` ou `conteste` |
| `POST /api/commandes/reclamations/{id}/arbitrer` | responsable du marché, admin — `validee` ou `rejetee` |
| `GET /api/commandes/fournisseurs/{id}/strikes` | responsable (son marché), admin (`marche_id` requis), fournisseur (son propre id + `marche_id`) |
| `POST /api/commandes/fournisseurs/{id}/suspendre` | responsable — seuil de suspension atteint |

Règles métier :

- **Acceptation** : chaque ligne est réservée dans `catalogue`. Si une réservation échoue
  (stock insuffisant, fournisseur bloqué), toutes les réservations de la commande sont
  libérées, la réponse est `422` et la commande reste `en_attente`.
- **Annulation** : libre pour le marchand en `en_attente`. En `acceptee` / `en_preparation`,
  seul le fournisseur peut approuver (le marchand reçoit `409 approbation_fournisseur_requise`).
  Interdite dès `en_livraison` / `prete_a_recuperer` / `livree`. Toute annulation après
  acceptation libère les réservations catalogue.
- **Réception** : toutes les lignes sont fournies avec `quantite_recue_kg`. Une réception
  conforme passe `receptionnee` ; un poids inférieur ou un motif `qualite` / `autre` crée une
  `reclamation` (`ecart_pct` calculé en bcmath) et passe la commande en `litige`.
  `commande.receptionnee` est publié dans tous les cas avec les quantités réellement reçues.
- **Paiements** : cumul en bcmath, refus au-delà du `montant_total` (`422 montant_depasse`),
  mise à jour de `statut_paiement` (`non_paye` / `partiel` / `paye`).
- **Strikes** : à l'arbitrage, la tolérance `tolerance_poids_pct` et la durée
  `duree_strike_mois` viennent de `marche`. Un strike est créé si `ecart_pct` dépasse la
  tolérance ou si le motif `qualite` est confirmé, avec au plus un strike par commande.
  `date_expiration = date_strike + duree_strike_mois`.
- **Alertes / suspension** : les strikes actifs non expirés sont comptés par
  `(fournisseur_id, marche_id)` ; l'alerte apparaît à `seuil_alerte_strikes`, la suspension
  est autorisée à `seuil_suspension_strikes` et publie `fournisseur.suspendu`.

**stock-ventes** (`/api/stock`, `stock_ventes_db`)

| Méthode et chemin | Accès |
| ----------------- | ----- |
| `GET /api/stock/stocks`, `GET /api/stock/stocks/alertes` | marchand — stocks et stocks sous seuil |
| `PUT /api/stock/stocks/{id}` | marchand propriétaire — `prix_vente_kg`, `seuil_alerte_kg` |
| `POST /api/stock/stocks/{id}/mouvements` | marchand propriétaire — `perte` (positive) ou `ajustement` signé |
| `GET /api/stock/ventes`, `GET /api/stock/ventes/{id}` | marchand propriétaire |
| `POST /api/stock/ventes` | marchand — brouillon, aucun mouvement de stock |
| `POST /api/stock/ventes/{id}/confirmer` | marchand — transaction + `lockForUpdate`, `422` si stock insuffisant |
| `POST /api/stock/ventes/{id}/annuler` | marchand — brouillon ou confirmée ; restitution du stock si confirmée |

Le consommateur `commande.receptionnee` insère `evenement_id` dans `evenements_traites` et
met à jour `stocks` (`quantite_kg += quantite_recue_kg`) dans la même transaction, avec un
`mouvements_stock` de type `reception` et `reference_type = commande`. Un rejeu est acquitté
sans second mouvement. Le premier stock créé reprend `prix_kg` comme `prix_vente_kg` initial
(le marchand l'ajuste ensuite).

La confirmation d'une vente verrouille toutes les lignes de stock, vérifie l'ensemble des
quantités avant d'écrire, puis décrémente et historise (`type = vente`). Un échec ne laisse
aucune écriture : la vente reste `brouillon`. L'annulation d'une vente confirmée restitue
les quantités et historise `annulation_vente`.

**Tests.** `commandes` : 22 tests (83 assertions) couvrant copie catalogue, réservation,
libération sur échec, réception/litige, événement, paiements, annulation et strikes/suspension
(dont lecture des strikes par le fournisseur lui-même).
`stock-ventes` : 13 tests (57 assertions) couvrant idempotence de l'événement, brouillon,
confirmation, refus de survendre (deux ventes successives), annulation, pertes/ajustements et
alertes. `marche` : 13 tests (46 assertions) dont le cloisonnement des loyers d'un marchand.
Aucune migration Laravel n'est créée.

### Phase 4 — frontend métier (fait)

Frontend unique React + Vite + TypeScript + Tailwind, servi par la gateway (`/`), qui ne parle
qu'à `/api/...`. La séparation logique / présentation est stricte : `src/api` (seule couche
réseau), `src/hooks` (état `chargement`/`donnees`/`erreur` + `AbortController`), `src/config`
(chemins par rôle), `src/types` (miroir des payloads français), `src/pages` et `src/components`
(aucun `fetch`, aucune URL d'API). Jeton JWT conservé dans `localStorage` (`souk.jeton`) et
injecté par un intercepteur Axios ; une réponse `401` déconnecte l'utilisateur.

| Route | Espace |
| ----- | ------ |
| `/login`, `/register` | public — inscription marchand/responsable/fournisseur (détails exploitation) |
| `/admin` | marchés, abonnements, responsables, validation des fournisseurs, suspension globale |
| `/responsable` | règles du marché, boutiques, loyers, arbitrage des litiges, strikes et suspension |
| `/marchand` | catalogue + panier mono-fournisseur, commandes, point de vente, stocks, loyers |
| `/fournisseur` | offres, commandes reçues, réclamations, strikes par marché |

`/` redirige vers l'espace du rôle ; toute autre route revient à `/`. Le panier du marchand
n'accepte qu'un fournisseur à la fois (message explicite sinon). Le point de vente calcule le
total en direct, signale un stock insuffisant avant l'appel et laisse la vente en brouillon si
la confirmation échoue. Les écrans de strikes s'appuient sur `GET .../strikes` par fournisseur
et par marché et affichent les seuils d'alerte et de suspension du marché.

Les montants affichés dans le panier et à la caisse passent par `montantLigne` /
`totalLignes` (`src/i18n/libelles.ts`) qui reproduisent la règle bcmath des services
(produit tronqué au centime, puis sommé). Sans cela, le total affiché peut différer d'un
centime du montant enregistré.

**Vérification.** `npm run build` (TypeScript strict) et `npm run lint` passent sans erreur.

### Phase 5 — DevOps et observabilité (fait)

**Métriques par service.** Chaque service expose `GET /metrics` (réseau Docker seulement :
la gateway ne route pas cette route). L'implémentation est identique dans les 5 services
(`app/Support/Metriques.php`, `app/Http/Middleware/CollecteMetriques.php`,
`app/Http/Controllers/MetriquesController.php`) et ne dépend d'aucun paquet externe :
les compteurs sont persistés dans `storage/app/metriques.json` sous `flock`, puis exposés
au format texte Prometheus 0.0.4.

| Métrique | Type | Origine |
| -------- | ---- | ------- |
| `souk_http_requests_total{method,route,status}` | counter | middleware global, hors `/metrics`, `/up`, `/health`, `/api/*/health` |
| `souk_http_request_duration_seconds{...}` (bucket/sum/count) | histogram | idem |
| `souk_database_up{database}` | gauge | `SELECT 1` sur la base du service |
| `souk_service_info{service,database,prefixe_api}` | gauge | identité du service |
| `orders_created_total` | counter | `commandes`, après commit de la création |
| `pos_sales_confirmed_total` | counter | `stock-ventes`, après commit de la confirmation de vente |

Le label `route` utilise le motif de route (ou le chemin avec les segments numériques
remplacés par `:id`) pour borner la cardinalité. Le label `service` est ajouté par
Prometheus depuis la cible de scrape, jamais émis par Laravel. Les compteurs métier sont
incrémentés uniquement après un commit réussi.

**Pile d'observabilité (Compose).** `prometheus` (`:9090`), `grafana` (`:3000`),
`mysqld-exporter` (`:9104`), `nginx-prometheus-exporter` (`:9113`) et le plugin
`rabbitmq_prometheus` (`:15692`, `infra/monitoring/rabbitmq.conf` active les métriques
par file). `infra/monitoring/prometheus.yml` scrape les 5 services (`job: laravel`, label
`service`), RabbitMQ, MySQL et Nginx. `mysqld-exporter` se connecte avec l'utilisateur
applicatif : `database/init/01-databases.sql` lui accorde `PROCESS`, `REPLICATION CLIENT`
et `SELECT ON *.*`. Grafana est pré-provisionné (datasource `prometheus`, dossier `SOUK`)
avec le tableau de bord `infra/monitoring/grafana/dashboards/souk-overview.json` : état
`up` des services, bases joignables, débit et latence p95 HTTP par service, profondeur des
files RabbitMQ, connexions MySQL, erreurs 5xx, cumuls `orders_created_total` et
`pos_sales_confirmed_total`.

**CI (Jenkins).** `infra/Jenkinsfile` (pipeline déclaratif, `githubPush`) : démarrage de
MySQL/RabbitMQ + Liquibase, `php artisan test` des 5 services, `npm ci && npm run build`
du frontend, validation Liquibase des 5 bases, puis build/push des images taguées
`${BUILD_NUMBER}` (5 services, frontend, liquibase) et mise à jour des tags dans
`infra/k8s/` (commit GitOps). Credentials : `souk-registry`, `souk-git`.

**Kubernetes / Argo CD.** `infra/k8s/` cible Docker Desktop (contexte local) :
`namespace.yaml`, `config.yaml` (ConfigMap + Secret de démonstration), `mysql.yaml`,
`rabbitmq.yaml`, `liquibase-job.yaml`, un Deployment + Service ClusterIP par service
(`auth-users`, `marche`, `catalogue`, `commandes`, `stock-ventes`), les deux workers
RabbitMQ, `frontend.yaml` (Nginx statique), `gateway-ingress.yaml` (ConfigMap Nginx avec
résolveur `kube-dns`, Service LoadBalancer `:8080` et Ingress optionnel).
`infra/argocd/application.yaml` pointe sur `infra/k8s` avec `prune: true` et
`selfHeal: true` ; les annotations `sync-wave` ordonnent namespace → bases → Job Liquibase
→ services. `infra/liquibase/Dockerfile` construit l'image du Job, `frontend/Dockerfile`
et `frontend/nginx.conf` l'image du frontend.

**Vérification effectuée.** `/metrics` répond `200` sur les 5 services (exposition
Prometheus valide, `souk_database_up{database}` à `1`), les 9 cibles Prometheus sont `up`,
Grafana charge la datasource et le tableau de bord, les compteurs métier s'incrémentent
après une commande et une vente réelles (`orders_created_total` et
`pos_sales_confirmed_total` à `1`). Tests des 5 services, Pint (`--test`) et
`npm run build` / `npm run lint` passent.

