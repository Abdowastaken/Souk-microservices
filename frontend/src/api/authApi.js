import { clientApi } from './client';

async function connexion(donnees) {
  const { data } = await clientApi.post('/auth/connexion', donnees);
  return data;
}

async function inscription(donnees) {
  const { data } = await clientApi.post('/auth/inscription', donnees);
  return data;
}

async function moi() {
  const { data } = await clientApi.get('/auth/moi');
  return data.utilisateur;
}

async function deconnexion() {
  await clientApi.post('/auth/deconnexion');
}

async function listerFournisseurs(statut = 'en_attente') {
  const { data } = await clientApi.get(
    '/auth/admin/fournisseurs',
    { params: { statut } },
  );
  return data.fournisseurs;
}

async function validerFournisseur(id) {
  const { data } = await clientApi.post(
    `/auth/admin/fournisseurs/${id}/valider`,
  );
  return data.fournisseur;
}

async function refuserFournisseur(id, motifRefus) {
  const { data } = await clientApi.post(
    `/auth/admin/fournisseurs/${id}/refuser`,
    { motif_refus: motifRefus },
  );
  return data.fournisseur;
}

async function listerUtilisateurs(filtres = {}) {
  const { data } = await clientApi.get(
    '/auth/admin/utilisateurs',
    {
      params: {
        role: filtres.role || undefined,
        statut: filtres.statut || undefined,
        marche_id: filtres.marche_id || undefined,
      },
    },
  );
  return data.utilisateurs;
}

async function creerResponsable(donnees) {
  const { data } = await clientApi.post('/auth/admin/responsables', donnees);
  return data.utilisateur;
}

async function suspendreUtilisateur(id) {
  const { data } = await clientApi.post(
    `/auth/admin/utilisateurs/${id}/suspendre`,
  );
  return data.utilisateur;
}

async function reactiverUtilisateur(id) {
  const { data } = await clientApi.post(
    `/auth/admin/utilisateurs/${id}/reactiver`,
  );
  return data.utilisateur;
}

export const authApi = {
  connexion,
  inscription,
  moi,
  deconnexion,
  listerFournisseurs,
  validerFournisseur,
  refuserFournisseur,
  listerUtilisateurs,
  creerResponsable,
  suspendreUtilisateur,
  reactiverUtilisateur,
};
