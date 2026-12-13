export type Role = 'admin' | 'responsable' | 'marchand' | 'fournisseur';

export type StatutUtilisateur = 'actif' | 'suspendu';

export type Sexe = 'homme' | 'femme';

export type TypeFournisseur = 'ferme' | 'cultivateur' | 'cooperative' | 'autre';

export type StatutValidation = 'en_attente' | 'valide' | 'refuse';

export interface Fournisseur {
  id: string;
  utilisateur_id: string;
  type: TypeFournisseur;
  ville: string;
  adresse: string | null;
  superficie_ha: string | null;
  cultures_principales: string | null;
  statut_validation: StatutValidation;
  valide_par: string | null;
  date_validation: string | null;
  motif_refus: string | null;
  cree_le: string | null;
  utilisateur?: Utilisateur;
}

export interface Utilisateur {
  id: string;
  nom: string;
  prenom: string | null;
  date_naissance: string | null;
  sexe: Sexe | null;
  telephone: string;
  email: string | null;
  adresse: string | null;
  ville: string | null;
  role: Role;
  marche_id: string | null;
  statut: StatutUtilisateur;
  derniere_connexion: string | null;
  cree_le: string | null;
  fournisseur?: Fournisseur | null;
}

export interface ReponseConnexion {
  jeton: string;
  type_jeton: string;
  expire_dans: number;
  utilisateur: Utilisateur;
}

export interface DonneesConnexion {
  telephone?: string;
  email?: string;
  mot_de_passe: string;
}

export interface DonneesFournisseurInscription {
  type: TypeFournisseur;
  ville: string;
  adresse?: string;
  superficie_ha?: number | string;
  cultures_principales?: string;
}

export interface DonneesInscription {
  nom: string;
  prenom?: string;
  telephone: string;
  email?: string;
  adresse?: string;
  ville?: string;
  mot_de_passe: string;
  mot_de_passe_confirmation: string;
  role: 'marchand' | 'fournisseur';
  marche_id?: number | string;
  fournisseur?: DonneesFournisseurInscription;
}

export interface DonneesResponsable {
  nom: string;
  prenom?: string;
  telephone: string;
  email?: string;
  adresse?: string;
  ville?: string;
  mot_de_passe: string;
  mot_de_passe_confirmation: string;
  marche_id: number | string;
}

export interface FiltresUtilisateurs {
  role?: Role | '';
  statut?: StatutUtilisateur | '';
  marche_id?: string;
}
