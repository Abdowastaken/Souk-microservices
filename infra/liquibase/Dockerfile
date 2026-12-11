# Image Liquibase contenant les 5 changelogs du dépôt.
# Contexte de build : racine du dépôt.
#   docker build -f infra/liquibase/Dockerfile -t souk/liquibase:latest .
FROM liquibase/liquibase:4.31

COPY --chown=liquibase:liquibase database/liquibase /liquibase/changelog
