import { clientApi } from './client';
import type { Fournisseur } from '../types/auth';
import type {
  DonneesOffre,
  FiltresOffres,
  Offre,
  Produit,
} from '../types/catalogue';

async function listerProduits(): Promise<Produit[]> {
  const { data } = await clientApi.get<{ produits: Produit[] }>(
    '/catalogue/produits',
    { params: { actif: 1 } },
  );
  return data.produits;
}

async function listerOffres(filtres: FiltresOffres = {}): Promise<Offre[]> {
  const { data } = await clientApi.get<{ offres: Offre[] }>(
    '/catalogue/offres',
    {
      params: {
        produit_id: filtres.produit_id || undefined,
        categorie: filtres.categorie || undefined,
        fournisseur_id: filtres.fournisseur_id || undefined,
        qualite: filtres.qualite || undefined,
      },
    },
  );
  return data.offres;
}

async function mesOffres(): Promise<{
  fournisseur: Fournisseur;
  offres: Offre[];
}> {
  const { data } = await clientApi.get<{
    fournisseur: Fournisseur;
    offres: Offre[];
  }>('/catalogue/offres/miennes');
  return data;
}

async function creerOffre(donnees: DonneesOffre): Promise<Offre> {
  const { data } = await clientApi.post<{ offre: Offre }>(
    '/catalogue/offres',
    donnees,
  );
  return data.offre;
}

async function modifierOffre(
  id: string,
  donnees: DonneesOffre,
): Promise<Offre> {
  const { data } = await clientApi.put<{ offre: Offre }>(
    `/catalogue/offres/${id}`,
    donnees,
  );
  return data.offre;
}

async function masquerOffre(id: string): Promise<Offre> {
  const { data } = await clientApi.post<{ offre: Offre }>(
    `/catalogue/offres/${id}/masquer`,
  );
  return data.offre;
}

async function publierOffre(id: string): Promise<Offre> {
  const { data } = await clientApi.post<{ offre: Offre }>(
    `/catalogue/offres/${id}/publier`,
  );
  return data.offre;
}

async function retirerOffre(id: string): Promise<Offre> {
  const { data } = await clientApi.post<{ offre: Offre }>(
    `/catalogue/offres/${id}/retirer`,
  );
  return data.offre;
}

export const catalogueApi = {
  listerProduits,
  listerOffres,
  mesOffres,
  creerOffre,
  modifierOffre,
  masquerOffre,
  publierOffre,
  retirerOffre,
};
