--liquibase formatted sql

--changeset souk:commandes-006-strikes
CREATE TABLE strikes (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  fournisseur_id  BIGINT UNSIGNED NOT NULL,
  marche_id       BIGINT UNSIGNED NOT NULL,
  reclamation_id  BIGINT UNSIGNED NOT NULL,
  date_strike     DATE NOT NULL,
  date_expiration DATE NOT NULL,
  statut          ENUM('actif','annule') NOT NULL DEFAULT 'actif',
  PRIMARY KEY (id),
  UNIQUE KEY uq_strikes_reclamation (reclamation_id),
  KEY idx_strikes_fournisseur_marche (fournisseur_id, marche_id, statut),
  CONSTRAINT fk_strikes_reclamation FOREIGN KEY (reclamation_id) REFERENCES reclamations (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS strikes;
