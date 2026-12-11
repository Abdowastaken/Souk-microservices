import { clientApi } from './client';
import type {
  DonneesConnexion,
  DonneesInscription,
  DonneesResponsable,
  FiltresUtilisateurs,
  Fournisseur,
  ReponseConnexion,
  StatutValidation,
  Utilisateur,
} from '../types/auth';

async function connexion(donnees: DonneesConnexion): Promise<ReponseConnexion> {
  const { data } = await clientApi.post<ReponseConnexion>('/auth/connexion', donnees);
  return data;
}

async function inscription(
  donnees: DonneesInscription,
): Promise<{ utilisateur: Utilisateur }> {
  const { data } = await clientApi.post<{ utilisateur: Utilisateur }>(
    '/auth/inscription',
    donnees,
  );
  return data;
}

async function moi(): Promise<Utilisateur> {
  const { data } = await clientApi.get<{ utilisateur: Utilisateur }>('/auth/moi');
  return data.utilisateur;
}

async function deconnexion(): Promise<void> {
  await clientApi.post('/auth/deconnexion');
}

async function listerFournisseurs(
  statut: StatutValidation = 'en_attente',
): Promise<Fournisseur[]> {
  const { data } = await clientApi.get<{ fournisseurs: Fournisseur[] }>(
    '/auth/admin/fournisseurs',
    { params: { statut } },
  );
  return data.fournisseurs;
}

async function validerFournisseur(id: string): Promise<Fournisseur> {
  const { data } = await clientApi.post<{ fournisseur: Fournisseur }>(
    `/auth/admin/fournisseurs/${id}/valider`,
  );
  return data.fournisseur;
}

async function refuserFournisseur(
  id: string,
  motifRefus: string,
): Promise<Fournisseur> {
  const { data } = await clientApi.post<{ fournisseur: Fournisseur }>(
    `/auth/admin/fournisseurs/${id}/refuser`,
    { motif_refus: motifRefus },
  );
  return data.fournisseur;
}

async function listerUtilisateurs(
  filtres: FiltresUtilisateurs = {},
): Promise<Utilisateur[]> {
  const { data } = await clientApi.get<{ utilisateurs: Utilisateur[] }>(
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

async function creerResponsable(
  donnees: DonneesResponsable,
): Promise<Utilisateur> {
  const { data } = await clientApi.post<{ utilisateur: Utilisateur }>(
    '/auth/admin/responsables',
    donnees,
  );
  return data.utilisateur;
}

async function suspendreUtilisateur(id: string): Promise<Utilisateur> {
  const { data } = await clientApi.post<{ utilisateur: Utilisateur }>(
    `/auth/admin/utilisateurs/${id}/suspendre`,
  );
  return data.utilisateur;
}

async function reactiverUtilisateur(id: string): Promise<Utilisateur> {
  const { data } = await clientApi.post<{ utilisateur: Utilisateur }>(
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
