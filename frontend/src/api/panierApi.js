import { clientApi } from './client';

/**
 * Panier du client connecté (service commandes, préfixe /commandes/client).
 * Repris de b70cf22 et adapté au stock des marchands : une ligne = un stock
 * (stock_id) ; un panier regroupe plusieurs marchands d'UN marché (409
 * panier_autre_marche sinon). Les prix ne sont jamais stockés : le backend
 * les relit dans stock-ventes à chaque lecture du panier.
 *
 * Panier renvoyé : { marchand_id (null si plusieurs), marche_id, marchands,
 * nombre_marchands, lignes (avec marchand_id), nombre_articles, problemes,
 * sous_total, frais_livraison_par_commande, frais_livraison (total) }.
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
 * Valide le panier : une commande par marchand, stock réservé, tout ou rien.
 * donnees : { mode_reception, telephone_contact, adresse_livraison, ville, note, date_souhaitee }.
 * Renvoie la liste des commandes créées.
 */
async function validerPanier(donnees) {
  const { data } = await clientApi.post('/commandes/client/panier/valider', donnees);
  return data.commandes ?? (data.commande ? [data.commande] : []);
}

export const panierApi = {
  lirePanier,
  ajouterLigne,
  modifierLigne,
  retirerLigne,
  viderPanier,
  validerPanier,
};
