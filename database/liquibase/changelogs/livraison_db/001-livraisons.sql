--liquibase formatted sql

--changeset souk:livraison-001-livraisons
-- Mission de livraison associée à une commande client. Aucune FK inter-bases :
-- les identifiants (client, marchand, marché, livreur) sont des copies locales.
CREATE TABLE livraisons (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_id      BIGINT UNSIGNED NOT NULL,                 -- -> commandes_db.commandes (copie)
  client_id        BIGINT UNSIGNED NOT NULL,                 -- -> utilisateurs_db.utilisateurs
  client_nom       VARCHAR(100) NULL,                        -- copie locale pour le livreur
  client_prenom    VARCHAR(100) NULL,                        -- copie locale pour le livreur
  marchand_id      BIGINT UNSIGNED NOT NULL,                 -- -> utilisateurs_db.utilisateurs
  marche_id        BIGINT UNSIGNED NULL,                     -- -> marche_db.marches (copie)
  livreur_id       BIGINT UNSIGNED NULL,                     -- -> utilisateurs_db.utilisateurs
  mode_livraison   VARCHAR(30) NOT NULL DEFAULT 'livraison',
  adresse          VARCHAR(255) NOT NULL,
  ville            VARCHAR(100) NOT NULL,
  telephone_client VARCHAR(30) NOT NULL,
  date_souhaitee   DATE NULL,
  date_reelle      DATE NULL,
  montant_total    DECIMAL(12,2) NULL,
  lignes_json      JSON NULL,                                -- snapshot {produit_id, produit_nom, quantite_kg, prix_kg}
  statut           ENUM('a_affecter','acceptee','en_cours','livree','echec') NOT NULL DEFAULT 'a_affecter',
  motif_echec      VARCHAR(255) NULL,
  created_at       TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_livraisons_commande (commande_id),
  KEY idx_livraisons_statut_marche (statut, marche_id),
  KEY idx_livraisons_livreur (livreur_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS livraisons;
