--liquibase formatted sql

--changeset souk:notifications-001-notifications
-- Notifications persistantes (SOUK : dispatch des livreurs). Chaque message
-- diffusé en temps réel sur un canal privé Reverb est d'abord écrit ici : le
-- frontend relit la liste après une reconnexion ou par sondage de secours.
-- destinataire_id -> utilisateurs_db.utilisateurs (copie, aucune FK inter-bases).
-- evenement_id : événement RabbitMQ d'origine ; l'unicité (evenement_id,
-- destinataire_id) empêche un doublon même si evenements_traites était purgée.
CREATE TABLE notifications (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  destinataire_id BIGINT UNSIGNED NOT NULL,
  destinataire_role ENUM('client','livreur','marchand') NOT NULL,
  type            VARCHAR(60)  NOT NULL,
  titre           VARCHAR(150) NOT NULL,
  corps           VARCHAR(500) NOT NULL,
  donnees         JSON NULL,
  evenement_id    CHAR(36) NULL,
  lue_le          TIMESTAMP NULL DEFAULT NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_notifications_evenement_destinataire (evenement_id, destinataire_id),
  KEY idx_notifications_non_lues (destinataire_id, lue_le),
  KEY idx_notifications_liste (destinataire_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--rollback DROP TABLE IF EXISTS notifications;
