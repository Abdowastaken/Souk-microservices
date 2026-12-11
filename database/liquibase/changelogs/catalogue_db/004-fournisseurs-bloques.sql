--liquibase formatted sql

--changeset souk:catalogue-004-fournisseurs-bloques
-- Offres masquées après une suspension (marche_id vide = toute la plateforme).
CREATE TABLE fournisseurs_bloques (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  fournisseur_id BIGINT UNSIGNED NOT NULL,
  marche_id      BIGINT UNSIGNED NULL,                      -- -> marche_db.marches
  created_at     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bloques_fournisseur_marche (fournisseur_id, marche_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS fournisseurs_bloques;
