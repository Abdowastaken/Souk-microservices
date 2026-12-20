--liquibase formatted sql

-- Dispatch des livreurs et suivi temps réel : destination GPS choisie par le
-- client (repère sur la carte) et étape de livraison reçue du microservice
-- livraison (jamais la position du livreur).

--changeset souk:commandes-012-01-destination-etape
ALTER TABLE commandes_client
  ADD COLUMN destination_latitude  DECIMAL(9,6) NULL AFTER ville,
  ADD COLUMN destination_longitude DECIMAL(9,6) NULL AFTER destination_latitude,
  ADD COLUMN livraison_etape ENUM('recherche','vers_marche','vers_client','arrive','sans_livreur') NULL AFTER statut;
--rollback ALTER TABLE commandes_client DROP COLUMN livraison_etape, DROP COLUMN destination_longitude, DROP COLUMN destination_latitude;

--changeset souk:commandes-012-02-destination-obligatoire
-- Coordonnées : les deux ou aucune, dans les bornes. Une commande en livraison
-- encore en cours exige une destination ; les commandes terminées avant cette
-- évolution (refusee, livree, retiree, annulee) n'en ont pas et restent valides.
ALTER TABLE commandes_client
  ADD CONSTRAINT ck_commandes_client_destination CHECK (
    (
      (destination_latitude IS NULL AND destination_longitude IS NULL)
      OR (destination_latitude BETWEEN -90 AND 90 AND destination_longitude BETWEEN -180 AND 180)
    )
    AND (
      mode_reception <> 'livraison'
      OR statut IN ('refusee','livree','retiree','annulee')
      OR (destination_latitude IS NOT NULL AND destination_longitude IS NOT NULL)
    )
  );
--rollback ALTER TABLE commandes_client DROP CHECK ck_commandes_client_destination;
