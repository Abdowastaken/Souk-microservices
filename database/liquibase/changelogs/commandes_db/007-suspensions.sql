--liquibase formatted sql

--changeset souk:commandes-007-suspensions
CREATE TABLE suspensions (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  fournisseur_id BIGINT UNSIGNED NOT NULL,
  marche_id      BIGINT UNSIGNED NULL,                      -- vide = toute la plateforme (admin)
  decide_par     BIGINT UNSIGNED NOT NULL,                  -- -> utilisateurs_db (responsable ou admin)
  motif          VARCHAR(255) NOT NULL,
  date_debut     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  date_fin       TIMESTAMP NULL,
  statut         ENUM('en_cours','levee') NOT NULL DEFAULT 'en_cours',
  PRIMARY KEY (id),
  KEY idx_suspensions_fournisseur_marche (fournisseur_id, marche_id, statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS suspensions;
