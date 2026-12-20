# Service `livraison`

Microservice Laravel 12 (PHP 8.3) des missions de livraison de SOUK.
Base dédiée : `livraison_db` (schéma Liquibase `database/liquibase/master-livraison_db.xml`,
changesets `database/liquibase/changelogs/livraison_db/`).

## Domaine

Table `livraisons` : une mission par commande (`UNIQUE commande_id`), statut
`ENUM('a_affecter','acceptee','en_cours','livree','echec')`, livré par `livreur_id`
(assigné à l'acceptation). Les identifiants inter-services (`commande_id`, `client_id`,
`marchand_id`, `marche_id`, `livreur_id`) sont des copies locales `BIGINT UNSIGNED` :
aucune clé étrangère inter-bases. `lignes_json` conserve l'instantané des lignes de
commande, `client_nom`/`client_prenom` et `montant_total` sont copiés à la création.

Table `livraison_historique` : trace horodatée de chaque transition
(`ancien_statut`, `nouveau_statut`, `commentaire`, `acteur_id`, `acteur_role`).
Table `evenements_traites` : idempotence du consommateur RabbitMQ (`evenement_id`).

### Cycle de vie

```
a_affecter ──accepter──▶ acceptee ──demarrer──▶ en_cours ──livrer──▶ livree
                             │                     │
                             └───────echec─────────┴──▶ echec (motif obligatoire)
```

Chaque transition est atomique (`DB::transaction` + `lockForUpdate`), vérifie le statut
courant et appartient au livreur assigné, ajoute la ligne d'historique dans la même
transaction, puis publie l'événement après le commit. Un échec de publication RabbitMQ
est journalisé sans annuler l'écriture métier.

## API (`/api/livraison`, via la gateway)

| Méthode et chemin | Rôle | Description |
| ----------------- | ---- | ----------- |
| `GET /api/livraison/health` | public | Santé |
| `GET /api/livraison/livraisons` | livreur, admin | Liste (livreur : ses missions ; admin : filtres `statut`, `marche_id`, `commande_id`) |
| `GET /api/livraison/livraisons/disponibles` | livreur, admin | Missions `a_affecter` sans livreur |
| `POST /api/livraison/livraisons` | admin | Création manuelle |
| `GET /api/livraison/livraisons/commande/{commande_id}` | client, livreur, admin | Suivi par commande (client : sa commande uniquement) |
| `GET /api/livraison/livraisons/{id}` | client, livreur, admin | Détail + historique |
| `POST /api/livraison/livraisons/{id}/accepter` | livreur | `a_affecter` → `acceptee`, assigne le livreur |
| `POST /api/livraison/livraisons/{id}/demarrer` | livreur assigné | `acceptee` → `en_cours` |
| `POST /api/livraison/livraisons/{id}/livrer` | livreur assigné | `en_cours` → `livree`, `date_reelle` = date du jour |
| `POST /api/livraison/livraisons/{id}/echec` | livreur assigné | `acceptee`/`en_cours` → `echec`, `motif` requis |
| `POST /interne/livraisons` | jeton de service | Création serveur à serveur (`X-Service-Token`), non exposée par la gateway |
| `GET /metrics` | interne | Métriques Prometheus |

Erreurs normalisées : `{"erreur": "...", "code": "..."}` (409 `transition_invalide`,
`livreur_non_assigne`, `commande_deja_livree`, `conflit_donnees` ; 422 `validation` ; etc.).

## Événements RabbitMQ

Exchange topic durable `souk.events`, DLX `souk.events.dlq`.

**Consommateur** (`php artisan rabbitmq:consommer`, queue durable
`souk.livraison.evenements`, `qos(0, 10, false)`) lié à `commande.prete_a_livrer` :

- valide le payload (`commande_id`, `client_id`, `marchand_id`, `adresse`, `ville`, `telephone_client`) ;
- ignore et acquitte si `mode_livraison !== 'livraison'` (retrait) ;
- dans une transaction unique : `insertOrIgnore` dans `evenements_traites`, contrôle du
  doublon `commande_id`, création de la `livraison` `a_affecter` et de l'historique initial ;
- `ack()` après commit, `nack(false)` en cas d'échec (message envoyé en DLQ).

**Publication** (publisher confirms activés, après commit) :

- `livraison.livree` : `{livraison_id, commande_id, livreur_id, date_reelle}` ;
- `livraison.echouee` : `{livraison_id, commande_id, livreur_id, motif}`.

## Configuration

Copier `.env.example` en `.env` ou utiliser Compose. Variables propres :
`SERVICE_NAME=livraison`, `DB_DATABASE=livraison_db`, `LIVRAISON_PORT=8006`,
`APP_KEY_LIVRAISON`, `JWT_SECRET` partagé, `SERVICE_TOKEN`, `RABBITMQ_*`.

## Tests

```bash
docker compose exec livraison php artisan test
docker compose exec --user root livraison ./vendor/bin/pint --test
```

Les tests de fonctionnalité (`tests/Feature/LivraisonTest.php`) couvrent l'idempotence
de `commande.prete_a_livrer`, l'ignorance des commandes hors livraison, le cycle
acceptation → démarrage → clôture, l'échec avec motif, la consultation client et la
création interne. Aucune migration Laravel : uniquement Liquibase.
