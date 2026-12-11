--liquibase formatted sql

--changeset souk:stock-ventes-004-mouvements-stock
-- Historique de chaque entrée ou sortie : quantite_kg positive = entrée, négative = sortie.
CREATE TABLE mouvements_stock (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  stock_id       BIGINT UNSIGNED NOT NULL,
  type           ENUM('reception','vente','annulation_vente','perte','ajustement') NOT NULL,
  quantite_kg    DECIMAL(10,3) NOT NULL,
  reference_type ENUM('commande','vente') NULL,
  reference_id   BIGINT UNSIGNED NULL,                      -- id de la commande (autre service) ou de la vente
  motif          VARCHAR(255) NULL,
  created_at     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mouvements_stock (stock_id, created_at),
  CONSTRAINT fk_mouvements_stock FOREIGN KEY (stock_id) REFERENCES stocks (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS mouvements_stock;
