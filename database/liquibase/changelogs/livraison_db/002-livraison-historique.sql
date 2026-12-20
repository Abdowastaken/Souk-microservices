--liquibase formatted sql

--changeset souk:livraison-002-livraison-historique
-- Historique chronologique des changements de statut d'une livraison.
CREATE TABLE livraison_historique (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  livraison_id  BIGINT UNSIGNED NOT NULL,
  ancien_statut ENUM('a_affecter','acceptee','en_cours','livree','echec') NULL,
  nouveau_statut ENUM('a_affecter','acceptee','en_cours','livree','echec') NOT NULL,
  commentaire   VARCHAR(255) NULL,
  acteur_id     BIGINT UNSIGNED NULL,
  acteur_role   VARCHAR(30) NULL,
  created_at    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_livraison_historique_livraison (livraison_id, created_at),
  CONSTRAINT fk_livraison_historique_livraison
    FOREIGN KEY (livraison_id) REFERENCES livraisons (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS livraison_historique;
