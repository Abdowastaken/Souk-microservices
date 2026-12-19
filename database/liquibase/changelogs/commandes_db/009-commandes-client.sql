--liquibase formatted sql

--changeset souk:commandes-009-commandes-client
-- Une commande peut désormais être passée par un client (particulier) :
-- marchand_id et marche_id deviennent facultatifs, client_id est ajouté.
-- Les commandes marchand existantes ne changent pas.
ALTER TABLE commandes
  MODIFY marchand_id BIGINT UNSIGNED NULL,
  MODIFY marche_id BIGINT UNSIGNED NULL,
  ADD COLUMN client_id BIGINT UNSIGNED NULL AFTER marchand_id,         -- -> utilisateurs_db.utilisateurs (role client)
  ADD COLUMN adresse_livraison VARCHAR(255) NULL AFTER mode_livraison,
  ADD COLUMN telephone_contact VARCHAR(20) NULL AFTER adresse_livraison,
  ADD KEY idx_commandes_client (client_id, statut),
  ADD CONSTRAINT ck_commandes_acheteur CHECK (marchand_id IS NOT NULL OR client_id IS NOT NULL);
--rollback ALTER TABLE commandes DROP CHECK ck_commandes_acheteur, DROP KEY idx_commandes_client, DROP COLUMN telephone_contact, DROP COLUMN adresse_livraison, DROP COLUMN client_id;
