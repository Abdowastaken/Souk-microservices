--liquibase formatted sql

--changeset souk:catalogue-005-evenements-traites
-- Événements RabbitMQ déjà traités (évite de traiter deux fois le même message).
CREATE TABLE evenements_traites (
  evenement_id CHAR(36) NOT NULL,
  traite_le    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (evenement_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS evenements_traites;
