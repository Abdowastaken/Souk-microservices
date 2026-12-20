--liquibase formatted sql

-- SOUK-36 : commande d'un client final chez UN marchand (prix de détail).
-- Table distincte de `commandes` (circuit de gros marchand -> fournisseur,
-- strikes, réclamations, statistiques), qui reste inchangée.

--changeset souk:commandes-010-01-commandes-client
-- montant_total = somme des lignes + frais_livraison (0 pour un retrait).
CREATE TABLE commandes_client (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  client_id         BIGINT UNSIGNED NOT NULL,                -- -> utilisateurs_db.utilisateurs (role client)
  client_nom        VARCHAR(100) NULL,                       -- copie (auth-users) pour le marchand et le livreur
  client_prenom     VARCHAR(100) NULL,                       -- copie
  marchand_id       BIGINT UNSIGNED NOT NULL,                -- -> utilisateurs_db.utilisateurs (role marchand)
  marche_id         BIGINT UNSIGNED NULL,                    -- -> marche_db.marches (copie du stock)
  mode_reception    ENUM('retrait','livraison') NOT NULL,
  telephone_contact VARCHAR(20) NOT NULL,
  adresse_livraison VARCHAR(255) NULL,
  ville             VARCHAR(100) NULL,
  note              VARCHAR(500) NULL,
  date_souhaitee    DATE NULL,
  statut            ENUM('en_attente','acceptee','refusee','en_preparation','prete_a_recuperer','prete_a_livrer','en_livraison','livree','retiree','annulee') NOT NULL DEFAULT 'en_attente',
  statut_paiement   ENUM('non_paye','paye') NOT NULL DEFAULT 'non_paye',
  frais_livraison   DECIMAL(8,2) NOT NULL DEFAULT 0,
  montant_total     DECIMAL(12,2) NOT NULL,
  motif             VARCHAR(255) NULL,
  decision_stock    ENUM('non_applicable','en_attente','remis_en_stock','perte') NOT NULL DEFAULT 'non_applicable',
  decision_stock_le TIMESTAMP NULL,
  created_at        TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_commandes_client_client (client_id, statut),
  KEY idx_commandes_client_marchand (marchand_id, statut),
  KEY idx_commandes_client_marche (marche_id, created_at),
  CONSTRAINT ck_commandes_client_livraison CHECK (mode_reception <> 'livraison' OR (adresse_livraison IS NOT NULL AND ville IS NOT NULL)),
  CONSTRAINT ck_commandes_client_montants CHECK (montant_total >= 0 AND frais_livraison >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS commandes_client;

--changeset souk:commandes-010-02-lignes-commande-client
-- Prix et nom copiés à la validation : la commande ne change plus si le
-- marchand modifie son prix de vente ensuite.
CREATE TABLE lignes_commande_client (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_client_id BIGINT UNSIGNED NOT NULL,
  stock_id           BIGINT UNSIGNED NOT NULL,               -- -> stock_ventes_db.stocks
  produit_id         BIGINT UNSIGNED NOT NULL,               -- -> catalogue_db.produits
  produit_nom        VARCHAR(100) NOT NULL,
  quantite_kg        DECIMAL(10,3) NOT NULL,
  prix_kg            DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_lignes_commande_client (commande_client_id),
  CONSTRAINT fk_lignes_commande_client FOREIGN KEY (commande_client_id) REFERENCES commandes_client (id) ON DELETE CASCADE,
  CONSTRAINT ck_lignes_commande_client_quantite CHECK (quantite_kg > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS lignes_commande_client;

--changeset souk:commandes-010-03-commandes-client-historique
-- Une ligne par transition (timeline du client et du marchand).
CREATE TABLE commandes_client_historique (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_client_id BIGINT UNSIGNED NOT NULL,
  statut             ENUM('en_attente','acceptee','refusee','en_preparation','prete_a_recuperer','prete_a_livrer','en_livraison','livree','retiree','annulee') NOT NULL,
  acteur_id          BIGINT UNSIGNED NULL,                   -- NULL : système (événement de livraison)
  acteur_role        VARCHAR(20) NOT NULL,
  motif              VARCHAR(255) NULL,
  created_at         TIMESTAMP(3) NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_historique_commande_client (commande_client_id, created_at),
  CONSTRAINT fk_historique_commande_client FOREIGN KEY (commande_client_id) REFERENCES commandes_client (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS commandes_client_historique;
