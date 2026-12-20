# SOUK — Plateforme de vente en gros de fruits et légumes

Monorepo de la plateforme : 5 microservices Laravel 12, 5 bases MySQL 8.0 isolées,
frontend React (Vite + TypeScript + Tailwind), RabbitMQ, gateway Nginx, schéma géré
par Liquibase. Observabilité Prometheus/Grafana, CI Jenkins et déploiement GitOps
Kubernetes/Argo CD.

**Toute la documentation d'architecture et les conventions sont dans `AGENTS.md` (racine du
dépôt local, non versionné).** Le schéma de référence est [`bd.sql`](../bd.sql).

## Démarrage rapide (Windows)

Prérequis : Docker Desktop (mode Linux containers), Docker Compose v2.

```powershell
copy .env.example .env
docker compose up -d --build
docker compose ps
```

Liquibase applique les 5 changelogs automatiquement, puis les 5 services, la gateway,
le frontend et la pile d'observabilité démarrent.

| Point d'entrée            | URL                                      |
| ------------------------- | ---------------------------------------- |
| Application (via gateway) | http://localhost:8080                    |
| Santé de la gateway       | http://localhost:8080/healthz            |
| Santé `auth-users`        | http://localhost:8080/api/auth/health    |
| RabbitMQ Management       | http://localhost:15672                   |
| Prometheus                | http://localhost:9090                    |
| Grafana                   | http://localhost:3000 (`GRAFANA_PORT`)   |
| Vite en direct            | http://localhost:5173                    |
| MySQL                     | localhost:3307                           |

Identifiants : RabbitMQ `souk` / `souk_secret`, Grafana `admin` / `souk`
(modifiables via `RABBITMQ_*` et `GRAFANA_ADMIN_*` dans `.env`).

> Si `3000` ou `9090` sont déjà pris sur l'hôte, définir `GRAFANA_PORT` /
> `PROMETHEUS_PORT` dans `.env`.

> Les ports `3000`, `3307`, `8001`–`8005`, `8080`, `9090`, `15672` et `15692` sont
> exposés sur l'hôte. Si `8080` est déjà pris, définir `GATEWAY_PORT` dans `.env`
> (adapter alors `APP_URL`).

Les identifiants MySQL applicatifs (`DB_USERNAME` / `DB_PASSWORD`) doivent rester
alignés avec `database/init/01-databases.sql`.

Liquibase applique les changelogs au premier démarrage. Pour les réappliquer après
un changement de schéma :

```powershell
docker compose run --rm liquibase
```

## Observabilité

Chaque service Laravel expose `GET /metrics` (réseau Docker uniquement, jamais via la
gateway) : requêtes et durées HTTP, disponibilité de sa base (`souk_database_up`),
mémoire PHP et compteurs métier `orders_created_total` / `pos_sales_confirmed_total`.
Prometheus scrape les 5 services, RabbitMQ (`:15692`), MySQL (mysqld-exporter) et
Nginx (nginx-prometheus-exporter).

Grafana est pré-provisionné : datasource Prometheus et tableau de bord
**SOUK — Vue d'ensemble** (santé des services, débit et latence HTTP, files RabbitMQ,
connexions MySQL, commandes et ventes). Aucune configuration manuelle.

```powershell
# Vérifier une exposition Prometheus
docker compose exec auth-users curl -s http://localhost:8000/metrics
```

Fichiers : `infra/monitoring/prometheus.yml`,
`infra/monitoring/grafana/provisioning/`, `infra/monitoring/grafana/dashboards/`.

## CI — Jenkins

`infra/Jenkinsfile` (pipeline déclaratif) : tests des 5 services, build frontend,
validation Liquibase, puis build/push d'images taguées `${BUILD_NUMBER}` et mise à jour
des tags dans `infra/k8s/` (commit GitOps pour Argo CD). Credentials Jenkins attendus :
`souk-registry` et `souk-git`.

## Kubernetes & Argo CD (Docker Desktop)

1. Activer Kubernetes : Docker Desktop → **Settings → Kubernetes → Enable Kubernetes**.
2. Construire les images localement (elles restent visibles du cluster Docker Desktop) :

```powershell
docker build -t souk/auth-users:latest   -f docker/php/Dockerfile services/auth-users
docker build -t souk/marche:latest       -f docker/php/Dockerfile services/marche
docker build -t souk/catalogue:latest    -f docker/php/Dockerfile services/catalogue
docker build -t souk/commandes:latest    -f docker/php/Dockerfile services/commandes
docker build -t souk/stock-ventes:latest -f docker/php/Dockerfile services/stock-ventes
docker build -t souk/frontend:latest     frontend
docker build -t souk/liquibase:latest    -f infra/liquibase/Dockerfile .
```

3. Appliquer les manifestes (ou laisser Argo CD le faire) :

```powershell
kubectl apply -f infra/k8s/namespace.yaml
kubectl apply -f infra/k8s/
kubectl -n souk get pods,pods -w
```

L'application est exposée par le Service `gateway` de type LoadBalancer :
**http://localhost:8080**. Le fichier `gateway-ingress.yaml` contient aussi un Ingress
optionnel (nécessite un contrôleur, ex. ingress-nginx).

4. Installer Argo CD et brancher l'application GitOps :

```powershell
kubectl create namespace argocd
kubectl apply -n argocd -f https://raw.githubusercontent.com/argoproj/argo-cd/stable/manifests/install.yaml

# Interface Argo CD sur https://localhost
kubectl patch svc argocd-server -n argocd -p '{\"spec\":{\"type\":\"LoadBalancer\"}}'

# Remplacer repoURL dans infra/argocd/application.yaml par l'URL du dépôt, puis :
kubectl apply -f infra/argocd/application.yaml
```

Mot de passe initial de l'admin Argo CD :

```powershell
kubectl -n argocd get secret argocd-initial-admin-secret `
  -o jsonpath="{.data.password}" |
  ForEach-Object { [Text.Encoding]::UTF8.GetString([Convert]::FromBase64String($_)) }
```

L'`Application` synchronise `infra/k8s/` avec `prune: true` et `selfHeal: true` ; les
annotations `sync-wave` ordonnent namespace → MySQL/RabbitMQ → Job Liquibase → services.

## Structure

```
gateway/            # Nginx : /api/auth, /api/marche, /api/catalogue, /api/commandes, /api/stock
database/init/      # création des 5 bases + utilisateur applicatif
database/liquibase/ # masters et changesets SQL (source de vérité du schéma)
docker/php/         # image PHP 8.3 partagée par les 5 services
services/           # auth-users, marche, catalogue, commandes, stock-ventes
frontend/           # React + Vite + TS + Tailwind (+ Dockerfile de production)
infra/              # monitoring, Jenkinsfile, k8s/, argocd/, image Liquibase
```

## Tests

```powershell
docker compose exec auth-users php artisan test
docker compose exec marche php artisan test
docker compose exec catalogue php artisan test
docker compose exec commandes php artisan test
docker compose exec stock-ventes php artisan test
cd frontend; npm run build; npm run lint
```

## Données de démonstration

Dans `.env`, conserver les délais de dispatch confortables pour les démos (voir `.env.example`) :

```env
DELAI_OFFRE_S=180
DELAI_RECHERCHE_S=180
POSITION_PEREMPTION_S=600
```

Après un premier démarrage (ou un `docker compose down -v`), seeder dans cet ordre —
les identifiants inter-services sont figés :

```powershell
docker compose exec auth-users    php artisan db:seed --force
docker compose exec marche        php artisan db:seed --force
docker compose exec catalogue     php artisan db:seed --force
docker compose exec stock-ventes  php artisan db:seed --force
```

| Compte          | Téléphone                   | Rôle          |
| --------------- | --------------------------- | ------------- |
| Admin           | `0600000001`                | `admin`       |
| Responsable     | `0600000002`                | `responsable` |
| Marchands       | `0600000003` / `0600000004` | `marchand`    |
| Fournisseurs    | `0600000005` / `0600000006` | `fournisseur` |

Marché 2 (Rabat) :

| Compte            | Email                   | Téléphone     | Rôle          | Marché | Validation      |
| ----------------- | ----------------------- | ------------- | ------------- | ------ | --------------- |
| Responsable 2     | `responsable2@souk.ma`  | `0600000012`  | `responsable` | 2      | actif           |
| Marchand 3        | `marchand3@souk.ma`     | `0600000013`  | `marchand`    | 2      | actif           |
| Marchand 4        | `marchand4@souk.ma`     | `0600000014`  | `marchand`    | 2      | actif           |
| Livreur 3         | `livreur3@souk.ma`      | `0600000015`  | `livreur`     | 2      | `valide` (moto) |

Mot de passe commun : `MotDePasse123!`. Détail des endpoints et règles : `AGENTS.md` §6.

## Périmètre

- Phase 1 : fondations, schéma, routage, healthchecks, squelette frontend.
- Phase 2 : authentification JWT, marchés/boutiques/loyers, catalogue/offres/réservations,
  consommation RabbitMQ des suspensions.
- Phase 3 : cycle de commande complet, stocks et ventes de détail, strikes/suspension.
- Phase 4 : frontend métier complet (admin, responsable, marchand, fournisseur).
- Phase 5 : métriques Prometheus, Grafana provisionné, pipeline Jenkins, manifests
  Kubernetes et GitOps Argo CD.
