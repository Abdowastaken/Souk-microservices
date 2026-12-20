--liquibase formatted sql

-- SOUK-36 : le client final achète sur le stock d'un marchand.

--changeset souk:stock-ventes-007-01-stocks-marche
-- Marché du stock (copie locale, aucune FK inter-bases) : catalogue public
-- filtré par marché. Renseigné à la réception, à la mise à jour par le
-- marchand et, pour l'existant, par la commande stocks:rattacher-marches.
ALTER TABLE stocks
  ADD COLUMN marche_id BIGINT UNSIGNED NULL AFTER marchand_id,             -- -> marche_db.marches (copie)
  ADD KEY idx_stocks_marche_quantite (marche_id, quantite_kg);
--rollback ALTER TABLE stocks DROP KEY idx_stocks_marche_quantite, DROP COLUMN marche_id;

--changeset souk:stock-ventes-007-02-mouvements-commande-client
-- Mouvements liés à une commande client : réservation (sortie), libération
-- (entrée). La perte réutilise le type « perte » existant.
ALTER TABLE mouvements_stock
  MODIFY type ENUM('reception','vente','annulation_vente','perte','ajustement','reservation_client','liberation_client') NOT NULL,
  MODIFY reference_type ENUM('commande','vente','commande_client') NULL;
--rollback ALTER TABLE mouvements_stock MODIFY type ENUM('reception','vente','annulation_vente','perte','ajustement') NOT NULL, MODIFY reference_type ENUM('commande','vente') NULL;

--changeset souk:stock-ventes-007-03-reservations-client
-- Une ligne par (commande client, stock). La quantité est sortie du stock à
-- la réservation ; le statut dit ce qu'elle est devenue :
--  reservee -> liberee (remise en vente) | perdue (perte déclarée) | vendue.
CREATE TABLE reservations_client (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_client_id BIGINT UNSIGNED NOT NULL,              -- -> commandes_db.commandes_client (copie)
  marchand_id        BIGINT UNSIGNED NOT NULL,
  stock_id           BIGINT UNSIGNED NOT NULL,
  quantite_kg        DECIMAL(10,3) NOT NULL,
  statut             ENUM('reservee','liberee','perdue','vendue') NOT NULL DEFAULT 'reservee',
  created_at         TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reservations_client_commande_stock (commande_client_id, stock_id),
  KEY idx_reservations_client_stock (stock_id),
  CONSTRAINT fk_reservations_client_stock FOREIGN KEY (stock_id) REFERENCES stocks (id),
  CONSTRAINT ck_reservations_client_quantite CHECK (quantite_kg > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS reservations_client;

--changeset souk:stock-ventes-007-04-ventes-en-ligne
-- Vente confirmée créée à la fin d'une commande client (canal en_ligne).
-- UNIQUE sur commande_client_id : une commande ne produit qu'une vente.
ALTER TABLE ventes
  ADD COLUMN canal ENUM('caisse','en_ligne') NOT NULL DEFAULT 'caisse' AFTER statut,
  ADD COLUMN commande_client_id BIGINT UNSIGNED NULL AFTER canal,         -- -> commandes_db.commandes_client (copie)
  ADD UNIQUE KEY uq_ventes_commande_client (commande_client_id);
--rollback ALTER TABLE ventes DROP KEY uq_ventes_commande_client, DROP COLUMN commande_client_id, DROP COLUMN canal;
