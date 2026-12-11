--liquibase formatted sql

--changeset souk:utilisateurs-003-reinitialisations-mot-de-passe
CREATE TABLE reinitialisations_mot_de_passe (
  telephone  VARCHAR(20)  NOT NULL,
  token      VARCHAR(255) NOT NULL,                         -- haché
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (telephone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS reinitialisations_mot_de_passe;
