import { clientApi } from './client';

/**
 * Panier du client connecté (service commandes, préfixe /commandes/client).
 * Repris de b70cf22 et adapté au stock des marchands : une ligne = un stock
 * (stock_id), un panier = un seul marchand. Les prix ne sont jamais stockés :
 * le backend les relit dans stock-ventes à chaque lecture du panier.
 *
 * Panier renvoyé : { marchand_id, marche_id, lignes, nombre_articles,
 * problemes, sous_total, frais_livraison }.
 */

async function lirePanier(signal) {
  const { data } = await clientApi.get('/commandes/client/panier', { signal });
  return data.panier;
}

async function ajouterLigne(stockId, quantiteKg) {
  const { data } = await clientApi.post('/commandes/client/panier/lignes', {
    stock_id: Number(stockId),
    quantite_kg: quantiteKg,
  });
  return data.panier;
}

async function modifierLigne(stockId, quantiteKg) {
  const { data } = await clientApi.put(`/commandes/client/panier/lignes/${stockId}`, {
    quantite_kg: quantiteKg,
  });
  return data.panier;
}

async function retirerLigne(stockId) {
  const { data } = await clientApi.delete(`/commandes/client/panier/lignes/${stockId}`);
  return data.panier;
}

async function viderPanier() {
  const { data } = await clientApi.delete('/commandes/client/panier');
  return data.panier;
}

/**
 * Valide le panier : une seule commande (un seul marchand), stock réservé.
 * donnees : { mode_reception, telephone_contact, adresse_livraison, ville, note, date_souhaitee }.
 */
async function validerPanier(donnees) {
  const { data } = await clientApi.post('/commandes/client/panier/valider', donnees);
  return data.commande;
}

export const panierApi = {
  lirePanier,
  ajouterLigne,
  modifierLigne,
  retirerLigne,
  viderPanier,
  validerPanier,
};
