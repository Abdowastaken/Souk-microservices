--liquibase formatted sql

--changeset souk:commandes-008-paniers
-- Panier d'un client (un seul panier par client). Les prix ne sont jamais
-- stockés : ils sont relus dans catalogue à chaque affichage et figés dans
-- lignes_commande uniquement à la validation.
CREATE TABLE paniers (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  client_id  BIGINT UNSIGNED NOT NULL,                      -- -> utilisateurs_db.utilisateurs (role client)
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_paniers_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS paniers;

--changeset souk:commandes-008-lignes-panier
CREATE TABLE lignes_panier (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  panier_id   BIGINT UNSIGNED NOT NULL,
  offre_id    BIGINT UNSIGNED NOT NULL,                     -- -> catalogue_db.offres
  quantite_kg DECIMAL(10,3) NOT NULL,
  created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lignes_panier_offre (panier_id, offre_id),
  CONSTRAINT fk_lignes_panier_panier FOREIGN KEY (panier_id) REFERENCES paniers (id) ON DELETE CASCADE,
  CONSTRAINT ck_lignes_panier_quantite CHECK (quantite_kg > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS lignes_panier;
