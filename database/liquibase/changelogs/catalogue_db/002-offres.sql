--liquibase formatted sql

--changeset souk:catalogue-002-offres
CREATE TABLE offres (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  fournisseur_id         BIGINT UNSIGNED NOT NULL,          -- -> utilisateurs_db.fournisseurs
  produit_id             BIGINT UNSIGNED NOT NULL,
  quantite_disponible_kg DECIMAL(10,3) NOT NULL,
  quantite_min_kg        DECIMAL(10,3) NOT NULL DEFAULT 1.000,
  prix_kg                DECIMAL(10,2) NOT NULL,
  qualite                ENUM('extra','premiere','deuxieme') NOT NULL DEFAULT 'premiere',
  date_publication       TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  date_disponibilite     DATE NULL,
  statut                 ENUM('active','epuisee','masquee','retiree') NOT NULL DEFAULT 'active',
  created_at             TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at             TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_offres_fournisseur (fournisseur_id),
  KEY idx_offres_produit_statut (produit_id, statut),
  CONSTRAINT fk_offres_produit FOREIGN KEY (produit_id) REFERENCES produits (id),
  CONSTRAINT ck_offres_quantite CHECK (quantite_disponible_kg >= 0),
  CONSTRAINT ck_offres_prix CHECK (prix_kg > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS offres;
