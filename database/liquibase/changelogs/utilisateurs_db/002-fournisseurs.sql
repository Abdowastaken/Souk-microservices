--liquibase formatted sql

--changeset souk:utilisateurs-002-fournisseurs
CREATE TABLE fournisseurs (
  id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id       BIGINT UNSIGNED NOT NULL,
  type                 ENUM('ferme','cultivateur','cooperative','autre') NOT NULL,
  ville                VARCHAR(100) NOT NULL,
  adresse              VARCHAR(255) NULL,
  superficie_ha        DECIMAL(10,2) NULL,
  cultures_principales VARCHAR(255) NULL,                   -- ex. "tomate, pomme de terre"
  statut_validation    ENUM('en_attente','valide','refuse') NOT NULL DEFAULT 'en_attente',
  valide_par           BIGINT UNSIGNED NULL,                -- admin qui a validé ou refusé
  date_validation      TIMESTAMP NULL,
  motif_refus          VARCHAR(255) NULL,
  created_at           TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_fournisseurs_utilisateur (utilisateur_id),
  KEY idx_fournisseurs_statut (statut_validation),
  CONSTRAINT fk_fournisseurs_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id) ON DELETE CASCADE,
  CONSTRAINT fk_fournisseurs_valide_par  FOREIGN KEY (valide_par)     REFERENCES utilisateurs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS fournisseurs;
