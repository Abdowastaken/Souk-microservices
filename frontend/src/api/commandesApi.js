import { clientApi } from './client';

async function creerCommande(donnees) {
  const { data } = await clientApi.post('/commandes', donnees);
  return data.commande;
}

async function listerCommandes(filtres = {}) {
  const { data } = await clientApi.get(
    '/commandes',
    { params: { statut: filtres.statut || undefined } },
  );
  return data.commandes;
}

async function detailCommande(id) {
  const { data } = await clientApi.get(`/commandes/${id}`);
  return data.commande;
}

async function actionCommande(id, action) {
  const { data } = await clientApi.post(`/commandes/${id}/${action}`);
  return data.commande;
}

async function receptionnerCommande(id, lignes) {
  const { data } = await clientApi.post(
    `/commandes/${id}/reception`,
    { lignes },
  );
  return data.commande;
}

async function listerPaiements(id) {
  const { data } = await clientApi.get(`/commandes/${id}/paiements`);
  return data;
}

async function enregistrerPaiement(id, donnees) {
  const { data } = await clientApi.post(`/commandes/${id}/paiements`, donnees);
  return data;
}

async function annulerCommande(id) {
  const { data } = await clientApi.post(`/commandes/${id}/annuler`);
  return data.commande;
}

async function listerReclamations(filtres = {}) {
  const { data } = await clientApi.get(
    '/commandes/reclamations',
    { params: { statut: filtres.statut || undefined } },
  );
  return data.reclamations;
}

async function repondreReclamation(id, decision, reponse) {
  const { data } = await clientApi.post(
    `/commandes/reclamations/${id}/repondre`,
    { decision, reponse_fournisseur: reponse },
  );
  return data.reclamation;
}

async function arbitrerReclamation(id, decision, motif) {
  const { data } = await clientApi.post(`/commandes/reclamations/${id}/arbitrer`, { decision, motif });
  return data;
}

async function etatStrikes(fournisseurId, marcheId) {
  const { data } = await clientApi.get(
    `/commandes/fournisseurs/${fournisseurId}/strikes`,
    { params: { marche_id: marcheId } },
  );
  return data.etat;
}

async function suspendreFournisseur(fournisseurId, donnees, marcheId) {
  const { data } = await clientApi.post(`/commandes/fournisseurs/${fournisseurId}/suspendre`, donnees, {
    params: { marche_id: marcheId },
  });
  return data;
}

/** Statistiques adaptées au rôle (admin, responsable, fournisseur, marchand). */
async function statistiques(mois) {
  const { data } = await clientApi.get('/commandes/statistiques', { params: { mois } });
  return data;
}

export const commandesApi = {
  statistiques,
  creerCommande,
  listerCommandes,
  detailCommande,
  actionCommande,
  receptionnerCommande,
  listerPaiements,
  enregistrerPaiement,
  annulerCommande,
  listerReclamations,
  repondreReclamation,
  arbitrerReclamation,
  etatStrikes,
  suspendreFournisseur,
};
