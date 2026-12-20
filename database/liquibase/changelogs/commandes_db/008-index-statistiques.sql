--liquibase formatted sql

-- SOUK-33 : statistiques des commandes.

--changeset souk:commandes-008-01-idx-commandes-marche-date
-- Périmètre responsable : commandes d'un marché sur une période.
CREATE INDEX idx_commandes_marche_date ON commandes (marche_id, created_at);
--rollback DROP INDEX idx_commandes_marche_date ON commandes;

--changeset souk:commandes-008-02-idx-commandes-date
-- Périmètre admin : toutes les commandes d'une période.
CREATE INDEX idx_commandes_date ON commandes (created_at);
--rollback DROP INDEX idx_commandes_date ON commandes;

--changeset souk:commandes-008-03-idx-strikes-statut-expiration
-- Strikes actifs non expirés, groupés par fournisseur.
CREATE INDEX idx_strikes_statut_expiration ON strikes (statut, date_expiration);
--rollback DROP INDEX idx_strikes_statut_expiration ON strikes;

--changeset souk:commandes-008-04-idx-commandes-date-statut-montant
-- Index couvrant du périmètre admin (commandes par statut, montant par mois) :
-- sans lui, MySQL préfère un balayage complet de la table. Mesuré sur
-- 200 000 commandes : ~100 ms -> ~50 ms.
CREATE INDEX idx_commandes_date_statut_montant ON commandes (created_at, statut, montant_total);
--rollback DROP INDEX idx_commandes_date_statut_montant ON commandes;

--changeset souk:commandes-008-05-drop-idx-commandes-date
-- idx_commandes_date est un préfixe de l'index couvrant : redondant.
DROP INDEX idx_commandes_date ON commandes;
--rollback CREATE INDEX idx_commandes_date ON commandes (created_at);

--changeset souk:commandes-008-06-idx-reclamations-date
-- Réclamations par statut sur une période (tous périmètres) : index couvrant,
-- la jointure vers commandes se fait ensuite par clé primaire. Mesuré sur
-- 20 000 réclamations : ~40-90 ms (balayage complet) -> ~10-17 ms.
CREATE INDEX idx_reclamations_date ON reclamations (created_at, statut, commande_id);
--rollback DROP INDEX idx_reclamations_date ON reclamations;
