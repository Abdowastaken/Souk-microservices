import type { Role, StatutValidation, TypeFournisseur } from '../types/auth';
import type {
  MotifReclamation,
  ModePaiement,
  ModeLivraison,
  StatutCommande,
  StatutPaiement,
  StatutReclamation,
} from '../types/commandes';
import type { Qualite, StatutOffre } from '../types/catalogue';
import type {
  StatutAbonnement,
  StatutBoutique,
  StatutLoyer,
  StatutMarche,
} from '../types/marche';
import type { StatutVente, TypeMouvement } from '../types/stock';

export const LIBELLES_ROLE: Record<Role, string> = {
  admin: 'Administrateur',
  responsable: 'Responsable de marché',
  marchand: 'Marchand',
  fournisseur: 'Fournisseur',
};

export const LIBELLES_VALIDATION: Record<StatutValidation, string> = {
  en_attente: 'En attente',
  valide: 'Validé',
  refuse: 'Refusé',
};

export const LIBELLES_TYPE_FOURNISSEUR: Record<TypeFournisseur, string> = {
  ferme: 'Ferme',
  cultivateur: 'Cultivateur',
  cooperative: 'Coopérative',
  autre: 'Autre',
};

export const LIBELLES_STATUT_COMMANDE: Record<StatutCommande, string> = {
  en_attente: 'En attente',
  acceptee: 'Acceptée',
  refusee: 'Refusée',
  en_preparation: 'En préparation',
  en_livraison: 'En livraison',
  prete_a_recuperer: 'Prête à récupérer',
  livree: 'Livrée',
  receptionnee: 'Réceptionnée',
  litige: 'Litige',
  annulee: 'Annulée',
};

export const LIBELLES_STATUT_PAIEMENT: Record<StatutPaiement, string> = {
  non_paye: 'Non payé',
  partiel: 'Partiel',
  paye: 'Payé',
};

export const LIBELLES_MODE_LIVRAISON: Record<ModeLivraison, string> = {
  livraison: 'Livraison',
  retrait: 'Retrait',
};

export const LIBELLES_MODE_PAIEMENT: Record<ModePaiement, string> = {
  especes: 'Espèces',
  virement: 'Virement',
  cheque: 'Chèque',
  autre: 'Autre',
};

export const LIBELLES_MOTIF: Record<MotifReclamation, string> = {
  poids_manquant: 'Poids manquant',
  qualite: 'Qualité',
  autre: 'Autre',
};

export const LIBELLES_STATUT_RECLAMATION: Record<StatutReclamation, string> = {
  ouverte: 'Ouverte',
  contestee: 'Contestée',
  validee: 'Validée',
  rejetee: 'Rejetée',
};

export const LIBELLES_QUALITE: Record<Qualite, string> = {
  extra: 'Extra',
  premiere: 'Première',
  deuxieme: 'Deuxième',
};

export const LIBELLES_STATUT_OFFRE: Record<StatutOffre, string> = {
  active: 'Active',
  masquee: 'Masquée',
  retiree: 'Retirée',
  epuisee: 'Épuisée',
};

export const LIBELLES_STATUT_MARCHE: Record<StatutMarche, string> = {
  actif: 'Actif',
  inactif: 'Inactif',
};

export const LIBELLES_STATUT_BOUTIQUE: Record<StatutBoutique, string> = {
  libre: 'Libre',
  occupee: 'Occupée',
};

export const LIBELLES_STATUT_ABONNEMENT: Record<StatutAbonnement, string> = {
  actif: 'Actif',
  expire: 'Expiré',
  annule: 'Annulé',
};

export const LIBELLES_STATUT_LOYER: Record<StatutLoyer, string> = {
  a_payer: 'À payer',
  paye: 'Payé',
  en_retard: 'En retard',
};

export const LIBELLES_STATUT_VENTE: Record<StatutVente, string> = {
  brouillon: 'Brouillon',
  confirmee: 'Confirmée',
  annulee: 'Annulée',
};

export const LIBELLES_TYPE_MOUVEMENT: Record<TypeMouvement, string> = {
  reception: 'Réception',
  vente: 'Vente',
  perte: 'Perte',
  ajustement: 'Ajustement',
  annulation_vente: 'Annulation de vente',
};

export function formaterMontant(valeur: string | number | null | undefined): string {
  if (valeur === null || valeur === undefined || valeur === '') {
    return '—';
  }

  const nombre = Number(valeur);

  if (Number.isNaN(nombre)) {
    return String(valeur);
  }

  return new Intl.NumberFormat('fr-FR', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(nombre);
}

export function formaterKg(
  valeur: string | number | null | undefined,
  decimales = 3,
): string {
  if (valeur === null || valeur === undefined || valeur === '') {
    return '—';
  }

  const nombre = Number(valeur);

  if (Number.isNaN(nombre)) {
    return String(valeur);
  }

  return new Intl.NumberFormat('fr-FR', {
    minimumFractionDigits: decimales,
    maximumFractionDigits: decimales,
  }).format(nombre);
}

export function formaterDate(valeur: string | null | undefined): string {
  if (!valeur) {
    return '—';
  }

  const date = new Date(valeur);

  if (Number.isNaN(date.getTime())) {
    return valeur;
  }

  return new Intl.DateTimeFormat('fr-FR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  }).format(date);
}

export function formaterDateHeure(valeur: string | null | undefined): string {
  if (!valeur) {
    return '—';
  }

  const date = new Date(valeur);

  if (Number.isNaN(date.getTime())) {
    return valeur;
  }

  return new Intl.DateTimeFormat('fr-FR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
}

export function dateDuJour(): string {
  return new Date().toISOString().slice(0, 10);
}

export function moisCourant(): string {
  return new Date().toISOString().slice(0, 7);
}

/**
 * Montant d'une ligne au centime près, avec la même règle que les services
 * (bcmath) : le produit quantité × prix est tronqué au centime avant d'être
 * additionné. Afficher le total calculé autrement ferait apparaître un écart
 * d'un centime entre l'écran et le montant réellement enregistré.
 */
export function montantLigne(
  quantiteKg: string | number,
  prixKg: string | number,
): number {
  const milliemes = Math.round(Number(quantiteKg) * 1000);
  const centimes = Math.round(Number(prixKg) * 100);

  if (!Number.isFinite(milliemes) || !Number.isFinite(centimes)) {
    return 0;
  }

  return Math.floor((milliemes * centimes) / 1000) / 100;
}

/** Somme de lignes, accumulée en centimes pour éviter les dérives flottantes. */
export function totalLignes(
  lignes: Array<{ quantite: string; prix: string }>,
): number {
  return (
    lignes.reduce(
      (centimes, ligne) =>
        centimes + Math.round(montantLigne(ligne.quantite, ligne.prix) * 100),
      0,
    ) / 100
  );
}
