--liquibase formatted sql

--changeset souk:commandes-001-commandes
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS commandes;
