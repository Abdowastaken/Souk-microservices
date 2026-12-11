--liquibase formatted sql

--changeset souk:marche-002-abonnements
CREATE TABLE abonnements (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  marche_id  BIGINT UNSIGNED NOT NULL,
  montant    DECIMAL(12,2) NOT NULL,
  date_debut DATE NOT NULL,
  date_fin   DATE NOT NULL,
  statut     ENUM('actif','expire','annule') NOT NULL DEFAULT 'actif',
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_abonnements_marche (marche_id),
  CONSTRAINT fk_abonnements_marche FOREIGN KEY (marche_id) REFERENCES marches (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS abonnements;
