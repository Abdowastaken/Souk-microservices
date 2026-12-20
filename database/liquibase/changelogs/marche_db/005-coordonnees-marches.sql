--liquibase formatted sql

--changeset souk:marche-005-01-coordonnees-marches
-- Coordonnées GPS du marché (point de départ des livraisons, dispatch par
-- distance). NULL tant que l'admin ne les a pas renseignées.
ALTER TABLE marches
  ADD COLUMN latitude  DECIMAL(9,6) NULL AFTER adresse,
  ADD COLUMN longitude DECIMAL(9,6) NULL AFTER latitude;
--rollback ALTER TABLE marches DROP COLUMN longitude, DROP COLUMN latitude;

--changeset souk:marche-005-02-coordonnees-bornes
ALTER TABLE marches
  ADD CONSTRAINT ck_marches_coordonnees CHECK (
    (latitude IS NULL AND longitude IS NULL)
    OR (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)
  );
--rollback ALTER TABLE marches DROP CHECK ck_marches_coordonnees;
