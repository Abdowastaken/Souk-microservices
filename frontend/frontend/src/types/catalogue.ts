export type CategorieProduit = 'legume' | 'fruit' | 'autre';

export type Qualite = 'extra' | 'premiere' | 'deuxieme';

export type StatutOffre = 'active' | 'masquee' | 'retiree' | 'epuisee';

export interface Produit {
  id: string;
  nom: string;
  categorie: CategorieProduit;
  actif: boolean;
}

export interface Offre {
  id: string;
  fournisseur_id: string;
  produit_id: string;
  quantite_disponible_kg: string;
  quantite_min_kg: string;
  prix_kg: string;
  qualite: Qualite;
  date_publication: string | null;
  date_disponibilite: string | null;
  statut: StatutOffre;
  produit?: Produit;
}

export interface FiltresOffres {
  produit_id?: string;
  categorie?: CategorieProduit | '';
  fournisseur_id?: string;
  qualite?: Qualite | '';
}

export interface DonneesOffre {
  produit_id?: number | string;
  quantite_disponible_kg?: number | string;
  quantite_min_kg?: number | string;
  prix_kg?: number | string;
  qualite?: Qualite;
  date_disponibilite?: string | null;
}
