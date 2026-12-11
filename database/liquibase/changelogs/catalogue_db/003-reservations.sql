--liquibase formatted sql

--changeset souk:catalogue-003-reservations
-- Quantités réservées par les commandes acceptées.
CREATE TABLE reservations (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  offre_id    BIGINT UNSIGNED NOT NULL,
  commande_id BIGINT UNSIGNED NOT NULL,                     -- -> commandes_db.commandes
  quantite_kg DECIMAL(10,3) NOT NULL,
  statut      ENUM('reservee','confirmee','liberee') NOT NULL DEFAULT 'reservee',
  created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reservations_commande_offre (commande_id, offre_id),
  CONSTRAINT fk_reservations_offre FOREIGN KEY (offre_id) REFERENCES offres (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS reservations;
