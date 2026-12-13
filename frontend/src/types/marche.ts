export type StatutMarche = 'actif' | 'inactif';

export type StatutBoutique = 'libre' | 'occupee';

export type StatutAbonnement = 'actif' | 'expire' | 'annule';

export type StatutLoyer = 'a_payer' | 'paye' | 'en_retard';

export interface Marche {
  id: string;
  nom: string;
  ville: string;
  adresse: string | null;
  responsable_id: string | null;
  tolerance_poids_pct: string;
  seuil_alerte_strikes: number;
  seuil_suspension_strikes: number;
  duree_strike_mois: number;
  statut: StatutMarche;
  cree_le: string | null;
}

/** Vue publique d'un marché actif (inscription d'un marchand). */
export interface MarchePublic {
  id: string;
  nom: string;
  ville: string;
}

export interface ReglesMarche {
  marche_id: string;
  tolerance_poids_pct: string;
  seuil_alerte_strikes: number;
  seuil_suspension_strikes: number;
  duree_strike_mois: number;
  statut: StatutMarche;
}

export interface DonneesMarche {
  nom?: string;
  ville?: string;
  adresse?: string;
  responsable_id?: number | string;
  tolerance_poids_pct?: number | string;
  seuil_alerte_strikes?: number;
  seuil_suspension_strikes?: number;
  duree_strike_mois?: number;
  statut?: StatutMarche;
}

export interface DonneesRegles {
  tolerance_poids_pct: number | string;
  seuil_alerte_strikes: number;
  seuil_suspension_strikes: number;
  duree_strike_mois: number;
}

export interface Boutique {
  id: string;
  marche_id: string;
  numero: string;
  nom_commerce: string | null;
  marchand_id: string | null;
  loyer_mensuel: string;
  statut: StatutBoutique;
  cree_le: string | null;
}

export interface DonneesBoutique {
  numero?: string;
  nom_commerce?: string;
  marchand_id?: number | string | null;
  loyer_mensuel?: number | string;
  statut?: StatutBoutique;
}

export interface Abonnement {
  id: string;
  marche_id: string;
  montant: string;
  date_debut: string;
  date_fin: string;
  statut: StatutAbonnement;
  cree_le: string | null;
}

export interface DonneesAbonnement {
  montant?: number | string;
  date_debut?: string;
  date_fin?: string;
  statut?: StatutAbonnement;
}

export interface Loyer {
  id: string;
  boutique_id: string;
  mois: string;
  montant: string;
  statut: StatutLoyer;
  date_paiement: string | null;
  boutique?: Boutique;
}

export interface FiltresLoyers {
  mois?: string;
  statut?: StatutLoyer | '';
}

export interface ReponseGenerationLoyers {
  marche_id: string;
  mois: string;
  loyers_crees: number;
  loyers_existants: number;
}
