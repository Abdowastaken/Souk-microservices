import { clientApi } from './client';

/**
 * Commandes des clients finaux (table commandes_client, distincte du circuit
 * de gros). Chaque commande renvoie `actions` : ce que le lecteur peut faire
 * maintenant (calculé par le serveur selon son rôle et le statut).
 * Listes : { commandes, pagination: { page, par_page, total, derniere_page } }.
 */

function parametresListe(filtres = {}) {
  return {
    statut: filtres.statut || undefined,
    decision_stock: filtres.decision_stock || undefined,
    page: filtres.page || undefined,
    per_page: filtres.par_page || undefined,
  };
}

/** Client : ses commandes. Admin et responsable : lecture de leur périmètre. */
async function lister(filtres, signal) {
  const { data } = await clientApi.get('/commandes/client', { signal, params: parametresListe(filtres) });
  return data;
}

/** Marchand : commandes reçues. */
async function listerRecues(filtres, signal) {
  const { data } = await clientApi.get('/commandes/client/recues', { signal, params: parametresListe(filtres) });
  return data;
}

async function detail(id, signal) {
  const { data } = await clientApi.get(`/commandes/client/${id}`, { signal });
  return data.commande;
}

/** Client (en_attente) ou marchand (avec motif). */
async function annuler(id, motif) {
  const { data } = await clientApi.post(`/commandes/client/${id}/annuler`, motif ? { motif } : {});
  return data.commande;
}

/** Actions du marchand sans corps : accepter, preparer, prete, retrait-effectue. */
async function action(id, nom) {
  const { data } = await clientApi.post(`/commandes/client/${id}/${nom}`);
  return data.commande;
}

async function refuser(id, motif) {
  const { data } = await clientApi.post(`/commandes/client/${id}/refuser`, { motif });
  return data.commande;
}

/** decision : 'remettre_en_stock' | 'perte'. Définitive (409 ensuite). */
async function decisionStock(id, decision) {
  const { data } = await clientApi.post(`/commandes/client/${id}/decision-stock`, { decision });
  return data.commande;
}

export const commandesClientApi = {
  lister,
  listerRecues,
  detail,
  annuler,
  action,
  refuser,
  decisionStock,
};

/** Émis après une action du marchand : la barre latérale relit ses compteurs. */
export const EVENEMENT_COMMANDES_CLIENT = 'souk:commandes-client-maj';
