# catalogue

Microservice SOUK — Produits, offres, réservations et blocages fournisseurs.

- Base de données : `catalogue_db` (exclusive, aucune FK inter-bases)
- Préfixe public via la gateway : `/api/catalogue`
- Sonde de vie : `GET /health` et `GET /api/catalogue/health`

Le schéma est géré par Liquibase (`database/liquibase/master-catalogue_db.xml`).
Les conventions et commandes sont décrites dans le `AGENTS.md` à la racine.
