--liquibase formatted sql

-- Rôles « client » (particulier qui commande chez les marchands) et
-- « livreur » (livre les commandes des marchands, validé par un admin ou par
-- le responsable de son marché).
-- Les changesets 001 à 003 ne sont pas modifiés (checksums Liquibase).

--changeset souk:utilisateurs-004-01-role-enum
-- Le rollback échoue tant que des comptes client ou livreur existent :
-- MySQL refuse de tronquer une valeur ENUM. Les supprimer d'abord.
ALTER TABLE utilisateurs
  MODIFY role ENUM('admin','responsable','marchand','fournisseur','client','livreur') NOT NULL;
--rollback ALTER TABLE utilisateurs MODIFY role ENUM('admin','responsable','marchand','fournisseur') NOT NULL;

--changeset souk:utilisateurs-004-02-ck-marche-requis
-- Un livreur est rattaché à un marché, comme un responsable ou un marchand.
ALTER TABLE utilisateurs DROP CHECK ck_marche_requis;
ALTER TABLE utilisateurs
  ADD CONSTRAINT ck_marche_requis CHECK (role NOT IN ('responsable','marchand','livreur') OR marche_id IS NOT NULL);
--rollback ALTER TABLE utilisateurs DROP CHECK ck_marche_requis;
--rollback ALTER TABLE utilisateurs ADD CONSTRAINT ck_marche_requis CHECK (role NOT IN ('responsable','marchand') OR marche_id IS NOT NULL);

--changeset souk:utilisateurs-004-03-livreurs
CREATE TABLE livreurs (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id    BIGINT UNSIGNED NOT NULL,
  type_vehicule     ENUM('velo','moto') NOT NULL,
  zone_livraison    VARCHAR(150) NULL,                      -- ex. "Maârif, Gauthier"
  statut_validation ENUM('en_attente','valide','refuse') NOT NULL DEFAULT 'en_attente',
  valide_par        BIGINT UNSIGNED NULL,                   -- admin ou responsable qui a validé ou refusé
  date_validation   TIMESTAMP NULL,
  motif_refus       VARCHAR(255) NULL,
  created_at        TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_livreurs_utilisateur (utilisateur_id),
  KEY idx_livreurs_statut (statut_validation),
  CONSTRAINT fk_livreurs_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id) ON DELETE CASCADE,
  CONSTRAINT fk_livreurs_valide_par  FOREIGN KEY (valide_par)     REFERENCES utilisateurs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS livreurs;

--changeset souk:utilisateurs-004-04-clients
-- Profil d'analyse du client final. Les données identifiantes restent dans
-- utilisateurs ; l'analyse passe par la vue v_clients_analyse.
CREATE TABLE clients (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id         BIGINT UNSIGNED NOT NULL,
  quartier               VARCHAR(100) NOT NULL,
  profession             VARCHAR(100) NULL,
  taille_foyer           TINYINT UNSIGNED NULL,
  mode_reception_prefere ENUM('livraison','retrait') NOT NULL,
  canal_decouverte       ENUM('bouche_a_oreille','reseaux_sociaux','publicite','autre') NOT NULL,
  consentement_donnees   TINYINT(1) NOT NULL,
  date_consentement      TIMESTAMP NOT NULL,
  created_at             TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at             TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_clients_utilisateur (utilisateur_id),
  CONSTRAINT fk_clients_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS clients;

--changeset souk:utilisateurs-004-05-v-clients-analyse
-- Vue destinée au data analyst : aucune donnée identifiante (nom, prénom,
-- CIN, téléphone, email, adresse, date de naissance exacte).
-- Seuls les clients ayant donné leur consentement y figurent.
CREATE VIEW v_clients_analyse AS
SELECT
  c.id AS client_id,
  CASE
    WHEN u.date_naissance IS NULL THEN NULL
    WHEN TIMESTAMPDIFF(YEAR, u.date_naissance, CURDATE()) < 18 THEN '<18'
    WHEN TIMESTAMPDIFF(YEAR, u.date_naissance, CURDATE()) <= 25 THEN '18-25'
    WHEN TIMESTAMPDIFF(YEAR, u.date_naissance, CURDATE()) <= 35 THEN '26-35'
    WHEN TIMESTAMPDIFF(YEAR, u.date_naissance, CURDATE()) <= 45 THEN '36-45'
    WHEN TIMESTAMPDIFF(YEAR, u.date_naissance, CURDATE()) <= 60 THEN '46-60'
    ELSE '60+'
  END AS tranche_age,
  u.sexe,
  u.ville,
  c.quartier,
  c.profession,
  c.taille_foyer,
  c.mode_reception_prefere,
  c.canal_decouverte,
  c.created_at
FROM clients c
JOIN utilisateurs u ON u.id = c.utilisateur_id
WHERE u.role = 'client'
  AND c.consentement_donnees = 1;
--rollback DROP VIEW IF EXISTS v_clients_analyse;
