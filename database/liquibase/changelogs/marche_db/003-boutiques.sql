--liquibase formatted sql

--changeset souk:marche-003-boutiques
CREATE TABLE boutiques (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  marche_id     BIGINT UNSIGNED NOT NULL,
  numero        VARCHAR(20) NOT NULL,
  nom_commerce  VARCHAR(150) NULL,
  marchand_id   BIGINT UNSIGNED NULL,                       -- -> utilisateurs_db.utilisateurs (vide = libre)
  loyer_mensuel DECIMAL(10,2) NOT NULL,
  statut        ENUM('libre','occupee') NOT NULL DEFAULT 'libre',
  created_at    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_boutiques_marche_numero (marche_id, numero),
  KEY idx_boutiques_marchand (marchand_id),
  CONSTRAINT fk_boutiques_marche FOREIGN KEY (marche_id) REFERENCES marches (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS boutiques;
