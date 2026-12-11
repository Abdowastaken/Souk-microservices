--liquibase formatted sql

--changeset souk:commandes-005-reclamations
CREATE TABLE reclamations (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_id        BIGINT UNSIGNED NOT NULL,
  motif              ENUM('poids_manquant','qualite','autre') NOT NULL,
  description        TEXT NULL,
  poids_attendu_kg   DECIMAL(10,3) NULL,
  poids_recu_kg      DECIMAL(10,3) NULL,
  ecart_pct          DECIMAL(5,2) NULL,                     -- calculé, comparé à la tolérance du marché
  photo_url          VARCHAR(255) NULL,
  statut             ENUM('ouverte','contestee','validee','rejetee') NOT NULL DEFAULT 'ouverte',
  reponse_fournisseur TEXT NULL,
  traitee_par        BIGINT UNSIGNED NULL,                  -- -> utilisateurs_db (responsable)
  created_at         TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reclamations_commande (commande_id),
  KEY idx_reclamations_statut (statut),
  CONSTRAINT fk_reclamations_commande FOREIGN KEY (commande_id) REFERENCES commandes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS reclamations;
