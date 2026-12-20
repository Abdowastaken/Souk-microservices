--liquibase formatted sql

-- SOUK-36 : panier du client final, sur le stock d'UN marchand.
-- Repris de b70cf22 (branche feature/api-panier-commande) et adapté :
-- la ligne porte un stock_id (stock-ventes) au lieu d'une offre de gros.

--changeset souk:commandes-009-01-paniers
-- Un panier par client. marchand_id fixe le marchand du panier (règle :
-- un panier = un marchand) ; il redevient NULL quand le panier est vidé.
-- Les prix ne sont jamais stockés : ils sont relus dans stock-ventes.
CREATE TABLE paniers (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  client_id   BIGINT UNSIGNED NOT NULL,                      -- -> utilisateurs_db.utilisateurs (role client)
  marchand_id BIGINT UNSIGNED NULL,                          -- -> utilisateurs_db.utilisateurs (role marchand)
  created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_paniers_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS paniers;

--changeset souk:commandes-009-02-lignes-panier
CREATE TABLE lignes_panier (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  panier_id   BIGINT UNSIGNED NOT NULL,
  stock_id    BIGINT UNSIGNED NOT NULL,                      -- -> stock_ventes_db.stocks
  quantite_kg DECIMAL(10,3) NOT NULL,
  created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lignes_panier_stock (panier_id, stock_id),
  CONSTRAINT fk_lignes_panier_panier FOREIGN KEY (panier_id) REFERENCES paniers (id) ON DELETE CASCADE,
  CONSTRAINT ck_lignes_panier_quantite CHECK (quantite_kg > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS lignes_panier;
