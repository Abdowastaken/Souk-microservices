import { clientApi } from './client';
import type {
  Commande,
  DonneesCommande,
  DonneesPaiement,
  DonneesSuspension,
  EtatStrikes,
  FiltresCommandes,
  FiltresReclamations,
  LigneReception,
  Paiement,
  Reclamation,
  ReponsePaiements,
  Strike,
  Suspension,
} from '../types/commandes';

async function creerCommande(donnees: DonneesCommande): Promise<Commande> {
  const { data } = await clientApi.post<{ commande: Commande }>(
    '/commandes',
    donnees,
  );
  return data.commande;
}

async function listerCommandes(
  filtres: FiltresCommandes = {},
): Promise<Commande[]> {
  const { data } = await clientApi.get<{ commandes: Commande[] }>(
    '/commandes',
    { params: { statut: filtres.statut || undefined } },
  );
  return data.commandes;
}

async function detailCommande(id: string): Promise<Commande> {
  const { data } = await clientApi.get<{ commande: Commande }>(
    `/commandes/${id}`,
  );
  return data.commande;
}

async function actionCommande(
  id: string,
  action:
    | 'accepter'
    | 'refuser'
    | 'preparer'
    | 'expedier'
    | 'prete'
    | 'livrer',
): Promise<Commande> {
  const { data } = await clientApi.post<{ commande: Commande }>(
    `/commandes/${id}/${action}`,
  );
  return data.commande;
}

async function receptionnerCommande(
  id: string,
  lignes: LigneReception[],
): Promise<Commande> {
  const { data } = await clientApi.post<{ commande: Commande }>(
    `/commandes/${id}/reception`,
    { lignes },
  );
  return data.commande;
}

async function listerPaiements(id: string): Promise<ReponsePaiements> {
  const { data } = await clientApi.get<ReponsePaiements>(
    `/commandes/${id}/paiements`,
  );
  return data;
}

async function enregistrerPaiement(
  id: string,
  donnees: DonneesPaiement,
): Promise<{ paiement: Paiement; commande: Commande }> {
  const { data } = await clientApi.post<{
    paiement: Paiement;
    commande: Commande;
  }>(`/commandes/${id}/paiements`, donnees);
  return data;
}

async function annulerCommande(id: string): Promise<Commande> {
  const { data } = await clientApi.post<{ commande: Commande }>(
    `/commandes/${id}/annuler`,
  );
  return data.commande;
}

async function listerReclamations(
  filtres: FiltresReclamations = {},
): Promise<Reclamation[]> {
  const { data } = await clientApi.get<{ reclamations: Reclamation[] }>(
    '/commandes/reclamations',
    { params: { statut: filtres.statut || undefined } },
  );
  return data.reclamations;
}

async function repondreReclamation(
  id: string,
  decision: 'accepte' | 'conteste',
  reponse: string,
): Promise<Reclamation> {
  const { data } = await clientApi.post<{ reclamation: Reclamation }>(
    `/commandes/reclamations/${id}/repondre`,
    { decision, reponse_fournisseur: reponse },
  );
  return data.reclamation;
}

async function arbitrerReclamation(
  id: string,
  decision: 'validee' | 'rejetee',
  motif?: string,
): Promise<{
  reclamation: Reclamation;
  strike: Strike | null;
  etat_strikes: EtatStrikes;
}> {
  const { data } = await clientApi.post<{
    reclamation: Reclamation;
    strike: Strike | null;
    etat_strikes: EtatStrikes;
  }>(`/commandes/reclamations/${id}/arbitrer`, { decision, motif });
  return data;
}

async function etatStrikes(
  fournisseurId: string,
  marcheId?: string,
): Promise<EtatStrikes> {
  const { data } = await clientApi.get<{ etat: EtatStrikes }>(
    `/commandes/fournisseurs/${fournisseurId}/strikes`,
    { params: { marche_id: marcheId } },
  );
  return data.etat;
}

async function suspendreFournisseur(
  fournisseurId: string,
  donnees: DonneesSuspension,
  marcheId?: string,
): Promise<{ suspension: Suspension; etat_strikes: EtatStrikes }> {
  const { data } = await clientApi.post<{
    suspension: Suspension;
    etat_strikes: EtatStrikes;
  }>(`/commandes/fournisseurs/${fournisseurId}/suspendre`, donnees, {
    params: { marche_id: marcheId },
  });
  return data;
}

export const commandesApi = {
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
