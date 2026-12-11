--liquibase formatted sql

--changeset souk:stock-ventes-002-ventes
CREATE TABLE ventes (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  marchand_id  BIGINT UNSIGNED NOT NULL,
  total        DECIMAL(12,2) NOT NULL DEFAULT 0,
  statut       ENUM('brouillon','confirmee','annulee') NOT NULL DEFAULT 'brouillon',
  created_at   TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  confirmee_le TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY idx_ventes_marchand_date (marchand_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS ventes;
