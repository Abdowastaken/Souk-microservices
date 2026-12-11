--liquibase formatted sql

--changeset souk:catalogue-001-produits
CREATE TABLE produits (
  id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom       VARCHAR(100) NOT NULL,
  categorie ENUM('legume','fruit','autre') NOT NULL,
  actif     TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_produits_nom (nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS produits;
