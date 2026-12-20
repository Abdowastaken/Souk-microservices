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

export const stockApi = {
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
