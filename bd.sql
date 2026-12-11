-- Application de vente en gros de fruits et légumes
-- Schéma MySQL complet (8.0.16 ou plus) : une base par microservice
--
-- Règle : aucune clé étrangère entre deux bases. Un identifiant venant d'un
-- autre service est un simple BIGINT (indiqué par un commentaire "-> service.table").
-- Quantités en kg : DECIMAL(10,3). Montants : DECIMAL(12,2).

-- =====================================================================
-- 1. SERVICE UTILISATEURS
-- =====================================================================
CREATE DATABASE IF NOT EXISTS utilisateurs_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE utilisateurs_db;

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
  mot_de_passe      VARCHAR(255) NOT NULL,                 -- haché (bcrypt)
  role               ENUM('admin','responsable','marchand','fournisseur') NOT NULL,
  marche_id          BIGINT UNSIGNED NULL,                  -- -> marche_db.marches
  statut             ENUM('actif','suspendu') NOT NULL DEFAULT 'actif',  -- suspension sur toute la plateforme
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
) ENGINE=InnoDB;

CREATE TABLE fournisseurs (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id    BIGINT UNSIGNED NOT NULL,
  type              ENUM('ferme','cultivateur','cooperative','autre') NOT NULL,
  ville             VARCHAR(100) NOT NULL,
  adresse           VARCHAR(255) NULL,
  superficie_ha     DECIMAL(10,2) NULL,
  cultures_principales VARCHAR(255) NULL,                   -- ex. "tomate, pomme de terre"
  statut_validation ENUM('en_attente','valide','refuse') NOT NULL DEFAULT 'en_attente',
  valide_par        BIGINT UNSIGNED NULL,                   -- admin qui a validé ou refusé
  date_validation   TIMESTAMP NULL,
  motif_refus       VARCHAR(255) NULL,
  created_at        TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_fournisseurs_utilisateur (utilisateur_id),
  KEY idx_fournisseurs_statut (statut_validation),
  CONSTRAINT fk_fournisseurs_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id) ON DELETE CASCADE,
  CONSTRAINT fk_fournisseurs_valide_par  FOREIGN KEY (valide_par)     REFERENCES utilisateurs (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE reinitialisations_mot_de_passe (
  telephone  VARCHAR(20)  NOT NULL,
  token      VARCHAR(255) NOT NULL,                         -- haché
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (telephone)
) ENGINE=InnoDB;

-- =====================================================================
-- 2. SERVICE MARCHE
-- =====================================================================
CREATE DATABASE IF NOT EXISTS marche_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE marche_db;

CREATE TABLE marches (
  id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom                      VARCHAR(150) NOT NULL,
  ville                    VARCHAR(100) NOT NULL,
  adresse                  VARCHAR(255) NULL,
  responsable_id           BIGINT UNSIGNED NULL,            -- -> utilisateurs_db.utilisateurs
  -- règles réglables par le responsable
  tolerance_poids_pct      DECIMAL(4,2) NOT NULL DEFAULT 2.00,
  seuil_alerte_strikes     TINYINT UNSIGNED NOT NULL DEFAULT 3,
  seuil_suspension_strikes TINYINT UNSIGNED NOT NULL DEFAULT 5,
  duree_strike_mois        TINYINT UNSIGNED NOT NULL DEFAULT 6,
  statut                   ENUM('actif','inactif') NOT NULL DEFAULT 'actif',
  created_at               TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at               TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_marches_responsable (responsable_id)
) ENGINE=InnoDB;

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
) ENGINE=InnoDB;

CREATE TABLE boutiques (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  marche_id     BIGINT UNSIGNED NOT NULL,
  numero        VARCHAR(20) NOT NULL,
  nom_commerce  VARCHAR(150) NULL,
  marchand_id   BIGINT UNSIGNED NULL,                       -- -> utilisateurs_db.utilisateurs (vide = libre)
  loyer_mensuel DECIMAL(10,2) NOT NULL,
  statut        ENUM('libre','occupee') NOT NULL DEFAULT 'libre',
  created_at    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_boutiques_marche_numero (marche_id, numero),
  KEY idx_boutiques_marchand (marchand_id),
  CONSTRAINT fk_boutiques_marche FOREIGN KEY (marche_id) REFERENCES marches (id) ON DELETE CASCADE
) ENGINE=InnoDB;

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
) ENGINE=InnoDB;

-- =====================================================================
-- 3. SERVICE CATALOGUE
-- =====================================================================
CREATE DATABASE IF NOT EXISTS catalogue_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE catalogue_db;

CREATE TABLE produits (
  id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom       VARCHAR(100) NOT NULL,
  categorie ENUM('legume','fruit','autre') NOT NULL,
  actif     TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_produits_nom (nom)
) ENGINE=InnoDB;

CREATE TABLE offres (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  fournisseur_id         BIGINT UNSIGNED NOT NULL,          -- -> utilisateurs_db.fournisseurs
  produit_id             BIGINT UNSIGNED NOT NULL,
  quantite_disponible_kg DECIMAL(10,3) NOT NULL,
  quantite_min_kg        DECIMAL(10,3) NOT NULL DEFAULT 1.000,
  prix_kg                DECIMAL(10,2) NOT NULL,
  qualite                ENUM('extra','premiere','deuxieme') NOT NULL DEFAULT 'premiere',
  date_publication      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  date_disponibilite     DATE NULL,
  statut                 ENUM('active','epuisee','masquee','retiree') NOT NULL DEFAULT 'active',
  created_at             TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at             TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_offres_fournisseur (fournisseur_id),
  KEY idx_offres_produit_statut (produit_id, statut),
  CONSTRAINT fk_offres_produit FOREIGN KEY (produit_id) REFERENCES produits (id),
  CONSTRAINT ck_offres_quantite CHECK (quantite_disponible_kg >= 0),
  CONSTRAINT ck_offres_prix CHECK (prix_kg > 0)
) ENGINE=InnoDB;

-- Quantités réservées par les commandes acceptées
CREATE TABLE reservations (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  offre_id    BIGINT UNSIGNED NOT NULL,
  commande_id BIGINT UNSIGNED NOT NULL,                     -- -> commandes_db.commandes
  quantite_kg DECIMAL(10,3) NOT NULL,
  statut      ENUM('reservee','confirmee','liberee') NOT NULL DEFAULT 'reservee',
  created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reservations_commande_offre (commande_id, offre_id),
  CONSTRAINT fk_reservations_offre FOREIGN KEY (offre_id) REFERENCES offres (id)
) ENGINE=InnoDB;

-- Offres masquées après une suspension (marche_id vide = toute la plateforme)
CREATE TABLE fournisseurs_bloques (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  fournisseur_id BIGINT UNSIGNED NOT NULL,
  marche_id      BIGINT UNSIGNED NULL,                      -- -> marche_db.marches
  created_at     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bloques_fournisseur_marche (fournisseur_id, marche_id)
) ENGINE=InnoDB;

-- Événements RabbitMQ déjà traités (évite de traiter deux fois le même message)
CREATE TABLE evenements_traites (
  evenement_id CHAR(36) NOT NULL,
  traite_le    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (evenement_id)
) ENGINE=InnoDB;

-- =====================================================================
-- 4. SERVICE COMMANDES
-- =====================================================================
CREATE DATABASE IF NOT EXISTS commandes_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE commandes_db;

CREATE TABLE commandes (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  marchand_id      BIGINT UNSIGNED NOT NULL,                -- -> utilisateurs_db.utilisateurs
  fournisseur_id   BIGINT UNSIGNED NOT NULL,                -- -> utilisateurs_db.fournisseurs
  marche_id        BIGINT UNSIGNED NOT NULL,                -- -> marche_db.marches (copié à la commande)
  mode_livraison   ENUM('livraison','retrait') NOT NULL,
  date_souhaitee   DATE NULL,
  statut           ENUM('en_attente','acceptee','refusee','en_preparation','en_livraison',
                        'prete_a_recuperer','livree','receptionnee','litige','annulee')
                   NOT NULL DEFAULT 'en_attente',
  statut_paiement  ENUM('non_paye','partiel','paye') NOT NULL DEFAULT 'non_paye',
  montant_total    DECIMAL(12,2) NOT NULL DEFAULT 0,
  created_at       TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_commandes_marchand (marchand_id, statut),
  KEY idx_commandes_fournisseur (fournisseur_id, statut),
  KEY idx_commandes_marche (marche_id)
) ENGINE=InnoDB;

CREATE TABLE lignes_commande (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_id       BIGINT UNSIGNED NOT NULL,
  offre_id          BIGINT UNSIGNED NOT NULL,               -- -> catalogue_db.offres
  produit_id        BIGINT UNSIGNED NOT NULL,               -- -> catalogue_db.produits
  produit_nom       VARCHAR(100) NOT NULL,                  -- copie du nom au moment de l'achat
  quantite_kg       DECIMAL(10,3) NOT NULL,
  prix_kg           DECIMAL(10,2) NOT NULL,                 -- prix du jour de l'achat
  quantite_recue_kg DECIMAL(10,3) NULL,                     -- rempli à la réception
  PRIMARY KEY (id),
  KEY idx_lignes_commande (commande_id),
  CONSTRAINT fk_lignes_commande FOREIGN KEY (commande_id) REFERENCES commandes (id) ON DELETE CASCADE,
  CONSTRAINT ck_lignes_quantite CHECK (quantite_kg > 0)
) ENGINE=InnoDB;

CREATE TABLE livraisons (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_id BIGINT UNSIGNED NOT NULL,
  mode        ENUM('livraison','retrait') NOT NULL,
  adresse     VARCHAR(255) NULL,
  date_prevue DATE NULL,
  date_reelle DATE NULL,
  statut      ENUM('planifiee','en_cours','terminee') NOT NULL DEFAULT 'planifiee',
  PRIMARY KEY (id),
  UNIQUE KEY uq_livraisons_commande (commande_id),
  CONSTRAINT fk_livraisons_commande FOREIGN KEY (commande_id) REFERENCES commandes (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE paiements (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_id BIGINT UNSIGNED NOT NULL,
  montant     DECIMAL(12,2) NOT NULL,
  mode        ENUM('especes','virement','cheque','autre') NOT NULL DEFAULT 'especes',
  date_paiement DATE NOT NULL,
  PRIMARY KEY (id),
  KEY idx_paiements_commande (commande_id),
  CONSTRAINT fk_paiements_commande FOREIGN KEY (commande_id) REFERENCES commandes (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE reclamations (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_id    BIGINT UNSIGNED NOT NULL,
  motif          ENUM('poids_manquant','qualite','autre') NOT NULL,
  description    TEXT NULL,
  poids_attendu_kg DECIMAL(10,3) NULL,
  poids_recu_kg    DECIMAL(10,3) NULL,
  ecart_pct        DECIMAL(5,2) NULL,                       -- calculé, comparé à la tolérance du marché
  photo_url        VARCHAR(255) NULL,
  statut         ENUM('ouverte','contestee','validee','rejetee') NOT NULL DEFAULT 'ouverte',
  reponse_fournisseur TEXT NULL,
  traitee_par    BIGINT UNSIGNED NULL,                      -- -> utilisateurs_db (responsable)
  created_at     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reclamations_commande (commande_id),
  KEY idx_reclamations_statut (statut),
  CONSTRAINT fk_reclamations_commande FOREIGN KEY (commande_id) REFERENCES commandes (id) ON DELETE CASCADE
) ENGINE=InnoDB;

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
) ENGINE=InnoDB;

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
) ENGINE=InnoDB;

-- =====================================================================
-- 5. SERVICE STOCK ET VENTES
-- =====================================================================
CREATE DATABASE IF NOT EXISTS stock_ventes_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE stock_ventes_db;

CREATE TABLE stocks (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  marchand_id    BIGINT UNSIGNED NOT NULL,                  -- -> utilisateurs_db.utilisateurs
  produit_id     BIGINT UNSIGNED NOT NULL,                  -- -> catalogue_db.produits
  produit_nom    VARCHAR(100) NOT NULL,                     -- copie locale du nom
  quantite_kg    DECIMAL(10,3) NOT NULL DEFAULT 0,
  prix_vente_kg  DECIMAL(10,2) NOT NULL,
  seuil_alerte_kg DECIMAL(10,3) NOT NULL DEFAULT 0,
  updated_at     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stocks_marchand_produit (marchand_id, produit_id),
  CONSTRAINT ck_stocks_quantite CHECK (quantite_kg >= 0)    -- le stock ne devient jamais négatif
) ENGINE=InnoDB;

CREATE TABLE ventes (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  marchand_id BIGINT UNSIGNED NOT NULL,
  total       DECIMAL(12,2) NOT NULL DEFAULT 0,
  statut      ENUM('brouillon','confirmee','annulee') NOT NULL DEFAULT 'brouillon',
  created_at  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  confirmee_le TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY idx_ventes_marchand_date (marchand_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE lignes_vente (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  vente_id    BIGINT UNSIGNED NOT NULL,
  stock_id    BIGINT UNSIGNED NOT NULL,
  quantite_kg DECIMAL(10,3) NOT NULL,
  prix_kg     DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_lignes_vente (vente_id),
  CONSTRAINT fk_lignes_vente_vente FOREIGN KEY (vente_id) REFERENCES ventes (id) ON DELETE CASCADE,
  CONSTRAINT fk_lignes_vente_stock FOREIGN KEY (stock_id) REFERENCES stocks (id),
  CONSTRAINT ck_lignes_vente_quantite CHECK (quantite_kg > 0)
) ENGINE=InnoDB;

-- Historique de chaque entrée ou sortie : quantite_kg positive = entrée, négative = sortie
CREATE TABLE mouvements_stock (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  stock_id       BIGINT UNSIGNED NOT NULL,
  type           ENUM('reception','vente','annulation_vente','perte','ajustement') NOT NULL,
  quantite_kg    DECIMAL(10,3) NOT NULL,
  reference_type ENUM('commande','vente') NULL,
  reference_id   BIGINT UNSIGNED NULL,                      -- id de la commande (autre service) ou de la vente
  motif          VARCHAR(255) NULL,
  created_at     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mouvements_stock (stock_id, created_at),
  CONSTRAINT fk_mouvements_stock FOREIGN KEY (stock_id) REFERENCES stocks (id)
) ENGINE=InnoDB;

CREATE TABLE evenements_traites (
  evenement_id CHAR(36) NOT NULL,
  traite_le    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (evenement_id)
);