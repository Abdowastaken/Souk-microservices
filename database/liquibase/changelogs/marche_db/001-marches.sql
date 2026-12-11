--liquibase formatted sql

--changeset souk:marche-001-marches
CREATE TABLE marches (
  id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom                      VARCHAR(150) NOT NULL,
  ville                    VARCHAR(100) NOT NULL,
  adresse                  VARCHAR(255) NULL,
  responsable_id           BIGINT UNSIGNED NULL,            -- -> utilisateurs_db.utilisateurs
  -- règles réglables par le responsable
  tolerance_poids_pct      DECIMAL(4,2) NOT NULL DEFAULT 2.00,
  seuil_alerte_strikes     TINYINT UNSIGNED NOT NULL DEFAULT 3,
  seuil_suspension_strikes TINYINT UNSIGNED NOT NULL DEFAULT 5,
  duree_strike_mois        TINYINT UNSIGNED NOT NULL DEFAULT 6,
  statut                   ENUM('actif','inactif') NOT NULL DEFAULT 'actif',
  created_at               TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at               TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_marches_responsable (responsable_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS marches;
