--liquibase formatted sql

--changeset souk:commandes-003-livraisons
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS livraisons;
