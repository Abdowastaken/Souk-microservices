import { clientApi } from './client';
import type {
  Abonnement,
  Boutique,
  DonneesAbonnement,
  DonneesBoutique,
  DonneesMarche,
  DonneesRegles,
  FiltresLoyers,
  Loyer,
  Marche,
  MarchePublic,
  ReglesMarche,
  ReponseGenerationLoyers,
} from '../types/marche';

async function listerMarches(): Promise<Marche[]> {
  const { data } = await clientApi.get<{ marches: Marche[] }>('/marche/marches');
  return data.marches;
}

/** Public : marchés actifs, pour choisir son marché à l'inscription. */
async function listerMarchesPublics(): Promise<MarchePublic[]> {
  const { data } = await clientApi.get<{ marches: MarchePublic[] }>(
    '/marche/marches/publics',
  );
  return data.marches;
}

async function detailMarche(id: string): Promise<Marche> {
  const { data } = await clientApi.get<{ marche: Marche }>(
    `/marche/marches/${id}`,
  );
  return data.marche;
}

async function creerMarche(donnees: DonneesMarche): Promise<Marche> {
  const { data } = await clientApi.post<{ marche: Marche }>(
    '/marche/marches',
    donnees,
  );
  return data.marche;
}

async function modifierMarche(
  id: string,
  donnees: DonneesMarche,
): Promise<Marche> {
  const { data } = await clientApi.put<{ marche: Marche }>(
    `/marche/marches/${id}`,
    donnees,
  );
  return data.marche;
}

async function reglesMarche(id: string): Promise<ReglesMarche> {
  const { data } = await clientApi.get<ReglesMarche>(
    `/marche/marches/${id}/regles`,
  );
  return data;
}

async function modifierRegles(
  id: string,
  donnees: DonneesRegles,
): Promise<Marche> {
  const { data } = await clientApi.put<{ marche: Marche }>(
    `/marche/marches/${id}/regles`,
    donnees,
  );
  return data.marche;
}

async function listerAbonnements(marcheId: string): Promise<Abonnement[]> {
  const { data } = await clientApi.get<{ abonnements: Abonnement[] }>(
    `/marche/marches/${marcheId}/abonnements`,
  );
  return data.abonnements;
}

async function creerAbonnement(
  marcheId: string,
  donnees: DonneesAbonnement,
): Promise<Abonnement> {
  const { data } = await clientApi.post<{ abonnement: Abonnement }>(
    `/marche/marches/${marcheId}/abonnements`,
    donnees,
  );
  return data.abonnement;
}

async function modifierAbonnement(
  id: string,
  donnees: DonneesAbonnement,
): Promise<Abonnement> {
  const { data } = await clientApi.put<{ abonnement: Abonnement }>(
    `/marche/abonnements/${id}`,
    donnees,
  );
  return data.abonnement;
}

async function listerBoutiques(marcheId: string): Promise<Boutique[]> {
  const { data } = await clientApi.get<{ boutiques: Boutique[] }>(
    `/marche/marches/${marcheId}/boutiques`,
  );
  return data.boutiques;
}

async function creerBoutique(
  marcheId: string,
  donnees: DonneesBoutique,
): Promise<Boutique> {
  const { data } = await clientApi.post<{ boutique: Boutique }>(
    `/marche/marches/${marcheId}/boutiques`,
    donnees,
  );
  return data.boutique;
}

async function modifierBoutique(
  id: string,
  donnees: DonneesBoutique,
): Promise<Boutique> {
  const { data } = await clientApi.put<{ boutique: Boutique }>(
    `/marche/boutiques/${id}`,
    donnees,
  );
  return data.boutique;
}

async function listerLoyers(
  marcheId: string,
  filtres: FiltresLoyers = {},
): Promise<Loyer[]> {
  const { data } = await clientApi.get<{ loyers: Loyer[] }>(
    `/marche/marches/${marcheId}/loyers`,
    {
      params: {
        mois: filtres.mois || undefined,
        statut: filtres.statut || undefined,
      },
    },
  );
  return data.loyers;
}

async function genererLoyers(
  marcheId: string,
  mois: string,
): Promise<ReponseGenerationLoyers> {
  const { data } = await clientApi.post<ReponseGenerationLoyers>(
    `/marche/marches/${marcheId}/loyers/generer`,
    { mois },
  );
  return data;
}

async function modifierLoyer(
  id: string,
  statut: 'a_payer' | 'paye' | 'en_retard',
  datePaiement?: string,
): Promise<Loyer> {
  const { data } = await clientApi.put<{ loyer: Loyer }>(
    `/marche/loyers/${id}`,
    { statut, date_paiement: datePaiement },
  );
  return data.loyer;
}

async function mesLoyers(filtres: FiltresLoyers = {}): Promise<Loyer[]> {
  const { data } = await clientApi.get<{ loyers: Loyer[] }>('/marche/loyers/miens', {
    params: {
      mois: filtres.mois || undefined,
      statut: filtres.statut || undefined,
    },
  });
  return data.loyers;
}

export const marcheApi = {
  listerMarches,
  listerMarchesPublics,
  detailMarche,
  creerMarche,
  modifierMarche,
  reglesMarche,
  modifierRegles,
  listerAbonnements,
  creerAbonnement,
  modifierAbonnement,
  listerBoutiques,
  creerBoutique,
  modifierBoutique,
  listerLoyers,
  genererLoyers,
  modifierLoyer,
  mesLoyers,
};
