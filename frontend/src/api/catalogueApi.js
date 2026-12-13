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

export const catalogueApi = {
  listerProduits,
  listerOffres,
  mesOffres,
  creerOffre,
  modifierOffre,
  masquerOffre,
  publierOffre,
  retirerOffre,
};
