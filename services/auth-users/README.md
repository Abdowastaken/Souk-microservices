# auth-users

Microservice SOUK — Comptes, rôles, fournisseurs et réinitialisation de mot de passe.

- Base de données : `utilisateurs_db` (exclusive, aucune FK inter-bases)
- Préfixe public via la gateway : `/api/auth`
- Sonde de vie : `GET /health` et `GET /api/auth/health`

Le schéma est géré par Liquibase (`database/liquibase/master-utilisateurs_db.xml`).
Les conventions et commandes sont décrites dans le `AGENTS.md` à la racine.
