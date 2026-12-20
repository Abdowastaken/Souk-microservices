--liquibase formatted sql

-- SOUK-33 : catalogue public et statistiques.

--changeset souk:catalogue-006-01-idx-offres-statut-produit-prix
-- Agrégats du catalogue public (offres actives groupées par produit, prix
-- min / moyen / max) et tri des offres d'un produit par prix.
CREATE INDEX idx_offres_statut_produit_prix ON offres (statut, produit_id, prix_kg);
--rollback DROP INDEX idx_offres_statut_produit_prix ON offres;

--changeset souk:catalogue-006-02-idx-offres-publication
-- Statistiques : offres publiées par mois.
CREATE INDEX idx_offres_publication ON offres (date_publication);
--rollback DROP INDEX idx_offres_publication ON offres;

--changeset souk:catalogue-006-03-idx-offres-publiques-couvrant
-- Index couvrant du catalogue public : le filtre de visibilité (quantité > 0,
-- fournisseur non bloqué) et les agrégats de prix se calculent sans lire la
-- table (EXPLAIN : « Covering index lookup »). Mesuré sur 150 000 offres :
-- ~650 ms -> ~230 ms pour la liste.
CREATE INDEX idx_offres_publiques_couvrant ON offres (statut, produit_id, prix_kg, quantite_disponible_kg, fournisseur_id);
--rollback DROP INDEX idx_offres_publiques_couvrant ON offres;

--changeset souk:catalogue-006-04-drop-idx-offres-statut-produit-prix
-- idx_offres_statut_produit_prix est un préfixe de l'index couvrant : redondant.
DROP INDEX idx_offres_statut_produit_prix ON offres;
--rollback CREATE INDEX idx_offres_statut_produit_prix ON offres (statut, produit_id, prix_kg);
