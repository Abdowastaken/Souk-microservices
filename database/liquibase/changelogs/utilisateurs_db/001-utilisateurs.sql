--liquibase formatted sql

--changeset souk:utilisateurs-001-utilisateurs
-- Table des comptes de la plateforme (tous rôles confondus).
CREATE TABLE utilisateurs (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom                VARCHAR(100) NOT NULL,
  prenom             VARCHAR(100) NULL,
  date_naissance     DATE         NULL,
  sexe               ENUM('homme','femme') NULL,
  cin                VARCHAR(255) NULL,                     -- chiffré par Laravel (cast "encrypted")
  cin_hash           CHAR(64)     NULL,                     -- HMAC-SHA256 du CIN : unicité et recherche
  telephone          VARCHAR(20)  NOT NULL,
  email              VARCHAR(150) NULL,
  adresse            VARCHAR(255) NULL,
  ville              VARCHAR(100) NULL,
  mot_de_passe       VARCHAR(255) NOT NULL,                 -- haché (bcrypt)
  role               ENUM('admin','responsable','marchand','fournisseur') NOT NULL,
  marche_id          BIGINT UNSIGNED NULL,                  -- -> marche_db.marches
  statut             ENUM('actif','suspendu') NOT NULL DEFAULT 'actif',
  derniere_connexion TIMESTAMP NULL,
  created_at         TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_utilisateurs_telephone (telephone),
  UNIQUE KEY uq_utilisateurs_email (email),
  UNIQUE KEY uq_utilisateurs_cin (cin_hash),
  KEY idx_utilisateurs_role (role),
  KEY idx_utilisateurs_marche (marche_id),
  CONSTRAINT ck_marche_requis CHECK (role NOT IN ('responsable','marchand') OR marche_id IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS utilisateurs;
