--liquibase formatted sql

-- SOUK-33 : statistiques du marchand.

--changeset souk:stock-ventes-006-01-idx-ventes-marchand-statut-confirmee
-- Ventes confirmées d'un marchand sur une période (confirmee_le).
CREATE INDEX idx_ventes_marchand_statut_confirmee ON ventes (marchand_id, statut, confirmee_le);
--rollback DROP INDEX idx_ventes_marchand_statut_confirmee ON ventes;
