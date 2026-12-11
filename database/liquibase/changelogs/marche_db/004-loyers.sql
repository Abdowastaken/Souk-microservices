--liquibase formatted sql

--changeset souk:marche-004-loyers
CREATE TABLE loyers (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  boutique_id   BIGINT UNSIGNED NOT NULL,
  mois          DATE NOT NULL,                              -- premier jour du mois concerné
  montant       DECIMAL(10,2) NOT NULL,
  statut        ENUM('a_payer','paye','en_retard') NOT NULL DEFAULT 'a_payer',
  date_paiement DATE NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_loyers_boutique_mois (boutique_id, mois),
  KEY idx_loyers_statut (statut),
  CONSTRAINT fk_loyers_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS loyers;
