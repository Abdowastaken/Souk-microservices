import { clientApi } from './client';

async function listerProduits() {
  const { data } = await clientApi.get(
    '/catalogue/produits',
    { params: { actif: 1 } },
  );
  return data.produits;
}

async function listerOffres(filtres = {}) {
  const { data } = await clientApi.get(
    '/catalogue/offres',
    {
      params: {
        produit_id: filtres.produit_id || undefined,
        categorie: filtres.categorie || undefined,
        fournisseur_id: filtres.fournisseur_id || undefined,
        qualite: filtres.qualite || undefined,
      },
    },
  );
  return data.offres;
}

async function mesOffres() {
  const { data } = await clientApi.get('/catalogue/offres/miennes');
  return data;
}

async function creerOffre(donnees) {
  const { data } = await clientApi.post('/catalogue/offres', donnees);
  return data.offre;
}

async function modifierOffre(id, donnees) {
  const { data } = await clientApi.put(`/catalogue/offres/${id}`, donnees);
  return data.offre;
}

async function masquerOffre(id) {
  const { data } = await clientApi.post(`/catalogue/offres/${id}/masquer`);
  return data.offre;
}

async function publierOffre(id) {
  const { data } = await clientApi.post(`/catalogue/offres/${id}/publier`);
  return data.offre;
}

async function retirerOffre(id) {
  const { data } = await clientApi.post(`/catalogue/offres/${id}/retirer`);
  return data.offre;
}

/**
 * Catalogue public (sans compte) : produits actifs avec agrégats de prix.
 * Réponse : { produits, pagination: { page, par_page, total, derniere_page } }.
 */
async function produitsPublics(filtres = {}, signal) {
  const { data } = await clientApi.get('/catalogue/public/produits', {
    signal,
    params: {
      categorie: filtres.categorie || undefined,
      q: filtres.q || undefined,
      tri: filtres.tri || undefined,
      page: filtres.page || undefined,
      per_page: filtres.par_page || undefined,
    },
  });
  return data;
}

/** Fiche produit publique et ses offres actives, triées par prix. */
async function produitPublic(id, signal) {
  const { data } = await clientApi.get(`/catalogue/public/produits/${id}`, { signal });
  return data.produit;
}

/** Statistiques (admin, responsable, fournisseur pour ses offres). */
async function statistiques(mois) {
  const { data } = await clientApi.get('/catalogue/statistiques', { params: { mois } });
  return data;
}

export const catalogueApi = {
  produitsPublics,
  produitPublic,
  statistiques,
  listerProduits,
  listerOffres,
  mesOffres,
  creerOffre,
  modifierOffre,
  masquerOffre,
  publierOffre,
  retirerOffre,
};
