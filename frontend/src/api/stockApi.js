import { clientApi } from './client';

async function listerStocks() {
  const { data } = await clientApi.get('/stock/stocks');
  return data;
}

async function listerAlertes() {
  const { data } = await clientApi.get('/stock/stocks/alertes');
  return data.alertes;
}

async function modifierStock(id, donnees) {
  const { data } = await clientApi.put(`/stock/stocks/${id}`, donnees);
  return data.stock;
}

async function enregistrerMouvement(id, donnees) {
  const { data } = await clientApi.post(`/stock/stocks/${id}/mouvements`, donnees);
  return data;
}

async function listerVentes() {
  const { data } = await clientApi.get('/stock/ventes');
  return data.ventes;
}

async function detailVente(id) {
  const { data } = await clientApi.get(`/stock/ventes/${id}`);
  return data.vente;
}

async function creerVente(donnees) {
  const { data } = await clientApi.post('/stock/ventes', donnees);
  return data.vente;
}

async function confirmerVente(id) {
  const { data } = await clientApi.post(`/stock/ventes/${id}/confirmer`);
  return data.vente;
}

async function annulerVente(id) {
  const { data } = await clientApi.post(`/stock/ventes/${id}/annuler`);
  return data.vente;
}

/** Statistiques du marchand : ventes, top produits, stocks en alerte. */
async function statistiques(mois) {
  const { data } = await clientApi.get('/stock/statistiques', { params: { mois } });
  return data;
}

/**
 * Public (sans compte) : produits en vente chez les marchands, au prix de détail.
 * Réponse : { produits: [{ stock_id, produit_id, produit_nom, categorie,
 * marchand_id, marche_id, prix_vente_kg, quantite_disponible_kg }], pagination }.
 */
async function produitsPublics(filtres = {}, signal) {
  const { data } = await clientApi.get('/stock/public/produits', {
    signal,
    params: {
      marche_id: filtres.marche_id || undefined,
      categorie: filtres.categorie || undefined,
      q: filtres.q || undefined,
      tri: filtres.tri || undefined,
      page: filtres.page || undefined,
      per_page: filtres.par_page || undefined,
    },
  });
  return data;
}

/** Public : un produit et ses stocks chez les marchands, du moins cher au plus cher. */
async function produitPublic(produitId, filtres = {}, signal) {
  const { data } = await clientApi.get(`/stock/public/produits/${produitId}`, {
    signal,
    params: { marche_id: filtres.marche_id || undefined },
  });
  return data;
}

export const stockApi = {
  produitsPublics,
  produitPublic,
  statistiques,
  listerStocks,
  listerAlertes,
  modifierStock,
  enregistrerMouvement,
  listerVentes,
  detailVente,
  creerVente,
  confirmerVente,
  annulerVente,
};
