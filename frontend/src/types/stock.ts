export type TypeMouvement = 'reception' | 'vente' | 'perte' | 'ajustement' | 'annulation_vente';

export type StatutVente = 'brouillon' | 'confirmee' | 'annulee';

export interface Stock {
  id: string;
  marchand_id: string;
  produit_id: string;
  produit_nom: string;
  quantite_kg: string;
  prix_vente_kg: string;
  seuil_alerte_kg: string;
  sous_seuil: boolean;
  updated_at: string | null;
}

export interface MouvementStock {
  id: string;
  stock_id: string;
  type: TypeMouvement;
  quantite_kg: string;
  reference_type: string | null;
  reference_id: string | null;
  motif: string | null;
  created_at: string | null;
}

export interface LigneVente {
  id: string;
  vente_id: string;
  stock_id: string;
  quantite_kg: string;
  prix_kg: string;
  montant_ligne: string;
  stock?: Stock;
}

export interface Vente {
  id: string;
  marchand_id: string;
  total: string;
  statut: StatutVente;
  created_at: string | null;
  confirmee_le: string | null;
  lignes?: LigneVente[];
}

export interface DonneesStock {
  prix_vente_kg?: number | string;
  seuil_alerte_kg?: number | string;
}

export interface DonneesMouvement {
  type: 'perte' | 'ajustement';
  quantite_kg: number | string;
  motif?: string;
}

export interface LigneVenteSaisie {
  stock_id: number | string;
  quantite_kg: number | string;
}

export interface DonneesVente {
  lignes: LigneVenteSaisie[];
}
