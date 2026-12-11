# commandes

Microservice SOUK — Commandes, livraisons, paiements, réclamations, strikes et suspensions.

- Base de données : `commandes_db` (exclusive, aucune FK inter-bases)
- Préfixe public via la gateway : `/api/commandes`
- Sonde de vie : `GET /health` et `GET /api/commandes/health`

Le schéma est géré par Liquibase (`database/liquibase/master-commandes_db.xml`).
Les conventions et commandes sont décrites dans le `AGENTS.md` à la racine.
