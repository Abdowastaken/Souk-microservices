--liquibase formatted sql

--changeset souk:commandes-004-paiements
CREATE TABLE paiements (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_id   BIGINT UNSIGNED NOT NULL,
  montant       DECIMAL(12,2) NOT NULL,
  mode          ENUM('especes','virement','cheque','autre') NOT NULL DEFAULT 'especes',
  date_paiement DATE NOT NULL,
  PRIMARY KEY (id),
  KEY idx_paiements_commande (commande_id),
  CONSTRAINT fk_paiements_commande FOREIGN KEY (commande_id) REFERENCES commandes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS paiements;
