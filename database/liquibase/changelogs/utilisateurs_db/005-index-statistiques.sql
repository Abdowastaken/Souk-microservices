--liquibase formatted sql

-- SOUK-33 : statistiques d'administration.

--changeset souk:utilisateurs-005-01-idx-utilisateurs-created-at
-- Inscriptions par mois (plage sur created_at).
CREATE INDEX idx_utilisateurs_created_at ON utilisateurs (created_at);
--rollback DROP INDEX idx_utilisateurs_created_at ON utilisateurs;
