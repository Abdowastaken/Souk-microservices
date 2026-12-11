--liquibase formatted sql

--changeset souk:stock-ventes-001-stocks
CREATE TABLE stocks (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  marchand_id     BIGINT UNSIGNED NOT NULL,                 -- -> utilisateurs_db.utilisateurs
  produit_id      BIGINT UNSIGNED NOT NULL,                 -- -> catalogue_db.produits
  produit_nom     VARCHAR(100) NOT NULL,                    -- copie locale du nom
  quantite_kg     DECIMAL(10,3) NOT NULL DEFAULT 0,
  prix_vente_kg   DECIMAL(10,2) NOT NULL,
  seuil_alerte_kg DECIMAL(10,3) NOT NULL DEFAULT 0,
  updated_at      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stocks_marchand_produit (marchand_id, produit_id),
  CONSTRAINT ck_stocks_quantite CHECK (quantite_kg >= 0)    -- le stock ne devient jamais négatif
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS stocks;
