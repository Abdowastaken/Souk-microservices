# stock-ventes

Microservice SOUK — Stocks marchands, ventes de détail et mouvements de stock.

- Base de données : `stock_ventes_db` (exclusive, aucune FK inter-bases)
- Préfixe public via la gateway : `/api/stock`
- Sonde de vie : `GET /health` et `GET /api/stock/health`

Le schéma est géré par Liquibase (`database/liquibase/master-stock_ventes_db.xml`).
Les conventions et commandes sont décrites dans le `AGENTS.md` à la racine.
