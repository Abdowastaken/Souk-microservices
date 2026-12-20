--liquibase formatted sql

-- Relance par tour de recherche : une relance du marchand ouvre un NOUVEAU
-- tour. Dans un tour, un livreur reçoit au plus une offre pour une mission ;
-- d'un tour à l'autre, il peut la recevoir de nouveau. Les lignes existantes
-- prennent tour = 1 (DEFAULT) : l'historique des offres est conservé.
--
-- Retour arrière du changeset 008-02 : il ÉCHOUE si des relances ont déjà
-- créé plusieurs offres pour le même couple (livraison_id, livreur_id) dans
-- des tours différents (l'ancien index unique ne peut pas être recréé) ; il
-- faut alors supprimer ces doublons avant de revenir en arrière.

--changeset souk:livraison-008-01-livraisons-tour-recherche
ALTER TABLE livraisons
  ADD COLUMN tour_recherche INT UNSIGNED NOT NULL DEFAULT 1 AFTER recherche_depuis_le;  -- tour en cours (1 à la création)
--rollback ALTER TABLE livraisons DROP COLUMN tour_recherche;

--changeset souk:livraison-008-02-offres-tour
-- Ordre imposé par MySQL : le nouvel index unique (qui commence aussi par
-- livraison_id) est créé AVANT la suppression de l'ancien, qui sert d'index à
-- la clé étrangère fk_offres_livraison_livraison.
ALTER TABLE offres_livraison
  ADD COLUMN tour INT UNSIGNED NOT NULL DEFAULT 1 AFTER livreur_id,
  ADD UNIQUE KEY uq_offres_livraison_tour_livreur (livraison_id, tour, livreur_id);
ALTER TABLE offres_livraison
  DROP INDEX uq_offres_livraison_livreur;
--rollback ALTER TABLE offres_livraison ADD UNIQUE KEY uq_offres_livraison_livreur (livraison_id, livreur_id);
--rollback ALTER TABLE offres_livraison DROP INDEX uq_offres_livraison_tour_livreur, DROP COLUMN tour;
