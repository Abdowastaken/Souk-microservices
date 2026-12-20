--liquibase formatted sql

--changeset souk:livraison-006-offres-livraison
-- Offres envoyées une par une aux livreurs, du plus proche au plus loin.
-- Un livreur ne reçoit qu'une offre par mission (UNIQUE).
CREATE TABLE offres_livraison (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  livraison_id BIGINT UNSIGNED NOT NULL,
  livreur_id   BIGINT UNSIGNED NOT NULL,
  rang         SMALLINT UNSIGNED NOT NULL,                   -- ordre d'envoi dans la mission
  distance_m   INT UNSIGNED NOT NULL,                        -- livreur -> marché au moment de l'envoi
  statut       ENUM('envoyee','acceptee','refusee','expiree','annulee') NOT NULL DEFAULT 'envoyee',
  envoyee_le   TIMESTAMP NOT NULL,
  expire_le    TIMESTAMP NOT NULL,
  repondue_le  TIMESTAMP NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_offres_livraison_livreur (livraison_id, livreur_id),
  KEY idx_offres_livraison_expiration (statut, expire_le),
  KEY idx_offres_livraison_livreur (livreur_id, statut),
  CONSTRAINT fk_offres_livraison_livraison FOREIGN KEY (livraison_id) REFERENCES livraisons (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS offres_livraison;
