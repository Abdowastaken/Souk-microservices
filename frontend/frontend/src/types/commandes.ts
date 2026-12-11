export type StatutCommande =
  | 'en_attente'
  | 'acceptee'
  | 'refusee'
  | 'en_preparation'
  | 'en_livraison'
  | 'prete_a_recuperer'
  | 'livree'
  | 'receptionnee'
  | 'litige'
  | 'annulee';

export type StatutPaiement = 'non_paye' | 'partiel' | 'paye';

export type ModeLivraison = 'livraison' | 'retrait';

export type ModePaiement = 'especes' | 'virement' | 'cheque' | 'autre';

export type MotifReclamation = 'poids_manquant' | 'qualite' | 'autre';

export type StatutReclamation = 'ouverte' | 'contestee' | 'validee' | 'rejetee';

export type StatutStrike = 'actif' | 'expire' | 'annule';

export interface LigneCommande {
  id: string;
  commande_id: string;
  offre_id: string;
  produit_id: string;
  produit_nom: string;
  quantite_kg: string;
  prix_kg: string;
  quantite_recue_kg: string | null;
  montant_ligne: string;
}

export interface Livraison {
  id: string;
  commande_id: string;
  mode: ModeLivraison;
  adresse: string | null;
  date_prevue: string | null;
  date_reelle: string | null;
  statut: string;
}

export interface Paiement {
  id: string;
  commande_id: string;
  montant: string;
  mode: ModePaiement;
  date_paiement: string | null;
}

export interface Strike {
  id: string;
  fournisseur_id: string;
  marche_id: string;
  reclamation_id: string;
  date_strike: string;
  date_expiration: string;
  statut: StatutStrike;
}

export interface Reclamation {
  id: string;
  commande_id: string;
  motif: MotifReclamation;
  description: string | null;
  poids_attendu_kg: string;
  poids_recu_kg: string;
  ecart_pct: string;
  photo_url: string | null;
  statut: StatutReclamation;
  reponse_fournisseur: string | null;
  traitee_par: string | null;
  created_at: string | null;
  strike?: Strike | null;
}

export interface Commande {
  id: string;
  marchand_id: string;
  fournisseur_id: string;
  marche_id: string;
  mode_livraison: ModeLivraison;
  date_souhaitee: string | null;
  statut: StatutCommande;
  statut_paiement: StatutPaiement;
  montant_total: string;
  montant_paye: string;
  created_at: string | null;
  updated_at: string | null;
  lignes?: LigneCommande[];
  livraison?: Livraison | null;
  paiements?: Paiement[];
  reclamations?: Reclamation[];
}

export interface LigneCommandeSaisie {
  offre_id: number | string;
  quantite_kg: number | string;
}

export interface DonneesCommande {
  mode_livraison: ModeLivraison;
  date_souhaitee?: string;
  adresse?: string;
  lignes: LigneCommandeSaisie[];
}

export interface LigneReception {
  ligne_id: number | string;
  quantite_recue_kg: number | string;
  motif?: MotifReclamation;
  description?: string;
}

export interface DonneesPaiement {
  montant: number | string;
  mode: ModePaiement;
  date_paiement?: string;
}

export interface ReponsePaiements {
  paiements: Paiement[];
  statut_paiement: StatutPaiement;
  montant_total: string;
  montant_paye: string;
}

export interface EtatStrikes {
  fournisseur_id: string;
  marche_id: string;
  strikes_actifs: number;
  seuil_alerte_strikes: number;
  seuil_suspension_strikes: number;
  alerte: boolean;
  suspension_possible: boolean;
  suspension_en_cours: boolean;
}

export interface Suspension {
  id: string;
  fournisseur_id: string;
  marche_id: string | null;
  decide_par: string;
  motif: string;
  date_debut: string | null;
  date_fin: string | null;
  statut: string;
}

export interface DonneesSuspension {
  motif: string;
  date_fin?: string;
}

export interface FiltresCommandes {
  statut?: StatutCommande | '';
}

export interface FiltresReclamations {
  statut?: StatutReclamation | '';
}
