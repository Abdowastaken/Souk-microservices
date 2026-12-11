--liquibase formatted sql

--changeset souk:stock-ventes-003-lignes-vente
CREATE TABLE lignes_vente (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  vente_id    BIGINT UNSIGNED NOT NULL,
  stock_id    BIGINT UNSIGNED NOT NULL,
  quantite_kg DECIMAL(10,3) NOT NULL,
  prix_kg     DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_lignes_vente (vente_id),
  CONSTRAINT fk_lignes_vente_vente FOREIGN KEY (vente_id) REFERENCES ventes (id) ON DELETE CASCADE,
  CONSTRAINT fk_lignes_vente_stock FOREIGN KEY (stock_id) REFERENCES stocks (id),
  CONSTRAINT ck_lignes_vente_quantite CHECK (quantite_kg > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS lignes_vente;
