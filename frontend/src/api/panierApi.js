import { clientApi } from './client';

/**
 * Panier et commandes du client connecté (service commandes).
 * Les prix et les totaux viennent toujours du backend : le front n'en calcule aucun.
 */

async function lirePanier() {
  const { data } = await clientApi.get('/commandes/panier');
  return data.panier;
}

async function ajouterLigne(offreId, quantiteKg) {
  const { data } = await clientApi.post('/commandes/panier/lignes', {
    offre_id: Number(offreId),
    quantite_kg: quantiteKg,
  });
  return data.panier;
}

async function modifierLigne(offreId, quantiteKg) {
  const { data } = await clientApi.put(`/commandes/panier/lignes/${offreId}`, {
    quantite_kg: quantiteKg,
  });
  return data.panier;
}

async function retirerLigne(offreId) {
  const { data } = await clientApi.delete(`/commandes/panier/lignes/${offreId}`);
  return data.panier;
}

async function viderPanier() {
  const { data } = await clientApi.delete('/commandes/panier');
  return data.panier;
}

/** Valide le panier : renvoie une commande par fournisseur. */
async function validerPanier(donnees) {
  const { data } = await clientApi.post('/commandes/panier/valider', donnees);
  return data.commandes;
}

/** Historique paginé : { commandes, pagination, resume }. */
async function mesCommandes(filtres = {}) {
  const { data } = await clientApi.get('/commandes/mes-commandes', {
    params: {
      statut: filtres.statut || undefined,
      numero: filtres.numero || undefined,
      du: filtres.du || undefined,
      au: filtres.au || undefined,
      page: filtres.page || undefined,
      par_page: filtres.par_page || undefined,
    },
  });
  return data;
}

export const panierApi = {
  lirePanier,
  ajouterLigne,
  modifierLigne,
  retirerLigne,
  viderPanier,
  validerPanier,
  mesCommandes,
};
