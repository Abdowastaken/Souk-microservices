# marche

Microservice SOUK — Marchés, abonnements, boutiques et loyers.

- Base de données : `marche_db` (exclusive, aucune FK inter-bases)
- Préfixe public via la gateway : `/api/marche`
- Sonde de vie : `GET /health` et `GET /api/marche/health`

Le schéma est géré par Liquibase (`database/liquibase/master-marche_db.xml`).
Les conventions et commandes sont décrites dans le `AGENTS.md` à la racine.
