--liquibase formatted sql

--changeset souk:commandes-002-lignes-commande
CREATE TABLE lignes_commande (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_id       BIGINT UNSIGNED NOT NULL,
  offre_id          BIGINT UNSIGNED NOT NULL,               -- -> catalogue_db.offres
  produit_id        BIGINT UNSIGNED NOT NULL,               -- -> catalogue_db.produits
  produit_nom       VARCHAR(100) NOT NULL,                  -- copie du nom au moment de l'achat
  quantite_kg       DECIMAL(10,3) NOT NULL,
  prix_kg           DECIMAL(10,2) NOT NULL,                 -- prix du jour de l'achat
  quantite_recue_kg DECIMAL(10,3) NULL,                     -- rempli à la réception
  PRIMARY KEY (id),
  KEY idx_lignes_commande (commande_id),
  CONSTRAINT fk_lignes_commande FOREIGN KEY (commande_id) REFERENCES commandes (id) ON DELETE CASCADE,
  CONSTRAINT ck_lignes_quantite CHECK (quantite_kg > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS lignes_commande;
