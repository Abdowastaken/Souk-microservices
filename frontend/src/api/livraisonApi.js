import { clientApi } from './client';

/**
 * Service livraison (/api/livraison). Le dispatch propose les courses une à
 * une (offre-en-cours) : il n'existe plus de liste de missions disponibles.
 */

async function lister(filtres = {}, signal) {
  const { data } = await clientApi.get('/livraison/livraisons', {
    signal,
    params: {
      statut: filtres.statut || undefined,
      marche_id: filtres.marche_id || undefined,
      commande_id: filtres.commande_id || undefined,
    },
  });

  return data.livraisons;
}

async function parId(id, signal) {
  const { data } = await clientApi.get(`/livraison/livraisons/${id}`, { signal });
  return data.livraison;
}

async function parCommande(commandeId, signal) {
  const { data } = await clientApi.get(`/livraison/livraisons/commande/${commandeId}`, { signal });
  return data.livraison;
}

/** « Récupérée » : le livreur a la commande, l'itinéraire bascule vers le client. */
async function demarrer(id) {
  const { data } = await clientApi.post(`/livraison/livraisons/${id}/demarrer`);
  return data.livraison;
}

async function livrer(id) {
  const { data } = await clientApi.post(`/livraison/livraisons/${id}/livrer`);
  return data.livraison;
}

async function signalerEchec(id, motif) {
  const { data } = await clientApi.post(`/livraison/livraisons/${id}/echec`, { motif });
  return data.livraison;
}

/** Possible seulement après le délai d'attente renvoyé par le serveur (409 sinon). */
async function annulerClientAbsent(id) {
  const { data } = await clientApi.post(`/livraison/livraisons/${id}/annuler-client-absent`);
  return data.livraison;
}

/** Marchand : relance la recherche d'une mission restée sans livreur. */
async function relancer(commandeId) {
  const { data } = await clientApi.post(`/livraison/livraisons/commande/${commandeId}/relancer`);
  return data.livraison;
}

/* --- Livreur validé : disponibilité, position, offres, course ------------- */

async function disponibilite(signal) {
  const { data } = await clientApi.get('/livraison/livreur/disponibilite', { signal });
  return data;
}

async function changerDisponibilite(disponible, position = null) {
  const { data } = await clientApi.put('/livraison/livreur/disponibilite', {
    disponible,
    ...(position
      ? { latitude: position.latitude, longitude: position.longitude, precision_m: position.precision_m }
      : {}),
  });

  return data.disponibilite;
}

async function envoyerPosition(position) {
  const { data } = await clientApi.put('/livraison/livreur/position', {
    latitude: position.latitude,
    longitude: position.longitude,
    precision_m: position.precision_m,
  });

  return data;
}

/** { offre, maintenant } : offre = null quand aucune course n'est proposée. */
async function offreEnCours(signal) {
  const { data } = await clientApi.get('/livraison/livreur/offre-en-cours', { signal });
  return data;
}

async function accepterOffre(id) {
  const { data } = await clientApi.post(`/livraison/livreur/offres/${id}/accepter`);
  return data.course;
}

async function refuserOffre(id) {
  await clientApi.post(`/livraison/livreur/offres/${id}/refuser`);
}

/** { course, delai_attente_client_min, rayon_proche_m, maintenant }. */
async function courseEnCours(signal) {
  const { data } = await clientApi.get('/livraison/livreur/course-en-cours', { signal });
  return data;
}

export const livraisonApi = {
  lister,
  parId,
  parCommande,
  demarrer,
  livrer,
  signalerEchec,
  annulerClientAbsent,
  relancer,
  disponibilite,
  changerDisponibilite,
  envoyerPosition,
  offreEnCours,
  accepterOffre,
  refuserOffre,
  courseEnCours,
};
