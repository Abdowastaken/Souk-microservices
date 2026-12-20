--liquibase formatted sql

--changeset souk:livraison-007-outbox-evenements
-- Outbox transactionnelle : l'événement est écrit dans la transaction du
-- changement d'état, puis publié sur RabbitMQ par le relais
-- (php artisan livraison:ticker). Rejeux sans doublon grâce à evenement_id.
CREATE TABLE outbox_evenements (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  evenement_id      CHAR(36) NOT NULL,
  type              VARCHAR(100) NOT NULL,
  enveloppe         JSON NOT NULL,
  cree_le           TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  publie_le         TIMESTAMP(3) NULL,
  tentatives        INT UNSIGNED NOT NULL DEFAULT 0,
  derniere_erreur   VARCHAR(500) NULL,
  prochain_essai_le TIMESTAMP(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_outbox_evenement (evenement_id),
  KEY idx_outbox_en_attente (publie_le, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS outbox_evenements;
