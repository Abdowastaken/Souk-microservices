--liquibase formatted sql

--changeset souk:livraison-005-livreurs-disponibilite
-- Disponibilité et dernière position connue d'un livreur. Une position plus
-- ancienne que POSITION_PEREMPTION_S rend le livreur inéligible au dispatch.
-- Jamais exposée au client.
CREATE TABLE livreurs_disponibilite (
  livreur_id       BIGINT UNSIGNED NOT NULL,                 -- -> utilisateurs_db.utilisateurs (role livreur)
  disponible       TINYINT(1) NOT NULL DEFAULT 0,
  marche_id        BIGINT UNSIGNED NULL,                     -- marché de rattachement du livreur (copie)
  ville_normalisee VARCHAR(100) NULL,                        -- ville de ce marché, normalisée
  latitude         DECIMAL(9,6) NULL,
  longitude        DECIMAL(9,6) NULL,
  precision_m      DECIMAL(8,1) NULL,
  position_maj_le  TIMESTAMP NULL,
  updated_at       TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (livreur_id),
  KEY idx_livreurs_disponibilite_ville (disponible, ville_normalisee),
  CONSTRAINT ck_livreurs_disponibilite_position CHECK (
    (latitude IS NULL AND longitude IS NULL)
    OR (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS livreurs_disponibilite;
