--liquibase formatted sql

--changeset souk:commandes-011-evenements-traites
-- Idempotence du consommateur RabbitMQ de commandes (livraison.livree,
-- livraison.echouee). Repris de b70cf22.
CREATE TABLE evenements_traites (
  evenement_id CHAR(36) NOT NULL,
  traite_le    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (evenement_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS evenements_traites;
