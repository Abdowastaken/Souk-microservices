import { clientApi } from './client';

async function lister(filtres = {}) {
  const { data } = await clientApi.get('/livraison/livraisons', {
    params: {
      statut: filtres.statut || undefined,
      marche_id: filtres.marche_id || undefined,
      commande_id: filtres.commande_id || undefined,
    },
  });

  return data.livraisons;
}

async function disponibles(filtres = {}) {
  const { data } = await clientApi.get('/livraison/livraisons/disponibles', {
    params: {
      marche_id: filtres.marche_id || undefined,
      commande_id: filtres.commande_id || undefined,
    },
  });

  return data.livraisons;
}

async function parId(id) {
  const { data } = await clientApi.get(`/livraison/livraisons/${id}`);
  return data.livraison;
}

async function parCommande(commandeId) {
  const { data } = await clientApi.get(
    `/livraison/livraisons/commande/${commandeId}`,
  );
  return data.livraison;
}

async function accepter(id) {
  const { data } = await clientApi.post(
    `/livraison/livraisons/${id}/accepter`,
  );
  return data.livraison;
}

async function demarrer(id) {
  const { data } = await clientApi.post(
    `/livraison/livraisons/${id}/demarrer`,
  );
  return data.livraison;
}

async function livrer(id) {
  const { data } = await clientApi.post(`/livraison/livraisons/${id}/livrer`);
  return data.livraison;
}

async function signalerEchec(id, motif) {
  const { data } = await clientApi.post(
    `/livraison/livraisons/${id}/echec`,
    { motif },
  );
  return data.livraison;
}

export const livraisonApi = {
  lister,
  disponibles,
  parId,
  parCommande,
  accepter,
  demarrer,
  livrer,
  signalerEchec,
};
