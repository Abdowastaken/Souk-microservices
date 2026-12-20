--liquibase formatted sql

-- Dispatch des livreurs un par un, suivi GPS et alerte de proximité.
-- Correspondance des statuts : a_affecter = recherche d'un livreur ;
-- acceptee = livreur en route vers le marché ; en_cours = commande récupérée,
-- en route vers le client ; livree ; echec ; annulee (commande annulée avant
-- la récupération).

--changeset souk:livraison-004-01-livraisons-dispatch
ALTER TABLE livraisons
  ADD COLUMN marche_nom              VARCHAR(150) NULL AFTER marche_id,
  ADD COLUMN marche_ville_normalisee VARCHAR(100) NULL AFTER marche_nom,      -- trim, minuscules, sans accents
  ADD COLUMN depart_latitude         DECIMAL(9,6) NULL AFTER marche_ville_normalisee,
  ADD COLUMN depart_longitude        DECIMAL(9,6) NULL AFTER depart_latitude,
  ADD COLUMN destination_latitude    DECIMAL(9,6) NULL AFTER ville,
  ADD COLUMN destination_longitude   DECIMAL(9,6) NULL AFTER destination_latitude,
  ADD COLUMN note_client             VARCHAR(500) NULL AFTER telephone_client,
  ADD COLUMN frais_livraison         DECIMAL(8,2) NULL AFTER montant_total,
  ADD COLUMN livreur_prenom          VARCHAR(100) NULL AFTER livreur_id,       -- copie montrée au marchand après acceptation
  ADD COLUMN livreur_telephone       VARCHAR(20) NULL AFTER livreur_prenom,
  ADD COLUMN recherche_depuis_le     TIMESTAMP NULL AFTER motif_echec,         -- début du tour de recherche (création ou relance)
  ADD COLUMN sans_livreur_le         TIMESTAMP NULL AFTER recherche_depuis_le,
  ADD COLUMN recuperee_le            TIMESTAMP NULL AFTER sans_livreur_le,
  ADD COLUMN proche_notifie_le       TIMESTAMP NULL AFTER recuperee_le,
  ADD COLUMN arrivee_le              TIMESTAMP NULL AFTER proche_notifie_le,
  MODIFY COLUMN statut ENUM('a_affecter','acceptee','en_cours','livree','echec','annulee') NOT NULL DEFAULT 'a_affecter';
--rollback ALTER TABLE livraisons DROP COLUMN marche_nom, DROP COLUMN marche_ville_normalisee, DROP COLUMN depart_latitude, DROP COLUMN depart_longitude, DROP COLUMN destination_latitude, DROP COLUMN destination_longitude, DROP COLUMN note_client, DROP COLUMN frais_livraison, DROP COLUMN livreur_prenom, DROP COLUMN livreur_telephone, DROP COLUMN recherche_depuis_le, DROP COLUMN sans_livreur_le, DROP COLUMN recuperee_le, DROP COLUMN proche_notifie_le, DROP COLUMN arrivee_le, MODIFY COLUMN statut ENUM('a_affecter','acceptee','en_cours','livree','echec') NOT NULL DEFAULT 'a_affecter';

--changeset souk:livraison-004-02-livraisons-coordonnees
ALTER TABLE livraisons
  ADD CONSTRAINT ck_livraisons_depart CHECK (
    (depart_latitude IS NULL AND depart_longitude IS NULL)
    OR (depart_latitude BETWEEN -90 AND 90 AND depart_longitude BETWEEN -180 AND 180)
  ),
  ADD CONSTRAINT ck_livraisons_destination CHECK (
    (destination_latitude IS NULL AND destination_longitude IS NULL)
    OR (destination_latitude BETWEEN -90 AND 90 AND destination_longitude BETWEEN -180 AND 180)
  ),
  ADD KEY idx_livraisons_dispatch (statut, sans_livreur_le);
--rollback ALTER TABLE livraisons DROP CHECK ck_livraisons_depart, DROP CHECK ck_livraisons_destination, DROP KEY idx_livraisons_dispatch;

--changeset souk:livraison-004-03-historique-annulee
ALTER TABLE livraison_historique
  MODIFY COLUMN ancien_statut ENUM('a_affecter','acceptee','en_cours','livree','echec','annulee') NULL,
  MODIFY COLUMN nouveau_statut ENUM('a_affecter','acceptee','en_cours','livree','echec','annulee') NOT NULL;
--rollback ALTER TABLE livraison_historique MODIFY COLUMN ancien_statut ENUM('a_affecter','acceptee','en_cours','livree','echec') NULL, MODIFY COLUMN nouveau_statut ENUM('a_affecter','acceptee','en_cours','livree','echec') NOT NULL;
