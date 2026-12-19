export const LIBELLES_ROLE = {
  admin: 'Administrateur',
  responsable: 'Responsable de marché',
  marchand: 'Marchand',
  fournisseur: 'Fournisseur',
  livreur: 'Livreur',
};

export const LIBELLES_VALIDATION = {
  en_attente: 'En attente',
  valide: 'Validé',
  refuse: 'Refusé',
};

export const LIBELLES_TYPE_FOURNISSEUR = {
  ferme: 'Ferme',
  cultivateur: 'Cultivateur',
  cooperative: 'Coopérative',
  autre: 'Autre',
};

export const LIBELLES_STATUT_COMMANDE = {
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

export const LIBELLES_STATUT_PAIEMENT = {
  non_paye: 'Non payé',
  partiel: 'Partiel',
  paye: 'Payé',
};

export const LIBELLES_MODE_LIVRAISON = {
  livraison: 'Livraison',
  retrait: 'Retrait',
};

export const LIBELLES_MODE_PAIEMENT = {
  especes: 'Espèces',
  virement: 'Virement',
  cheque: 'Chèque',
  autre: 'Autre',
};

export const LIBELLES_MOTIF = {
  poids_manquant: 'Poids manquant',
  qualite: 'Qualité',
  autre: 'Autre',
};

export const LIBELLES_STATUT_RECLAMATION = {
  ouverte: 'Ouverte',
  contestee: 'Contestée',
  validee: 'Validée',
  rejetee: 'Rejetée',
};

export const LIBELLES_QUALITE = {
  extra: 'Extra',
  premiere: 'Première',
  deuxieme: 'Deuxième',
};

export const LIBELLES_STATUT_OFFRE = {
  active: 'Active',
  masquee: 'Masquée',
  retiree: 'Retirée',
  epuisee: 'Épuisée',
};

export const LIBELLES_STATUT_MARCHE = {
  actif: 'Actif',
  inactif: 'Inactif',
};

export const LIBELLES_STATUT_BOUTIQUE = {
  libre: 'Libre',
  occupee: 'Occupée',
};

export const LIBELLES_STATUT_ABONNEMENT = {
  actif: 'Actif',
  expire: 'Expiré',
  annule: 'Annulé',
};

export const LIBELLES_STATUT_LOYER = {
  a_payer: 'À payer',
  paye: 'Payé',
  en_retard: 'En retard',
};

export const LIBELLES_STATUT_VENTE = {
  brouillon: 'Brouillon',
  confirmee: 'Confirmée',
  annulee: 'Annulée',
};

export const LIBELLES_STATUT_LIVRAISON = {
  a_affecter: 'À affecter',
  acceptee: 'Acceptée',
  en_cours: 'En cours',
  livree: 'Livrée',
  echec: 'Échec',
};

export const LIBELLES_ACTEUR_LIVRAISON = {
  systeme: 'Système',
  service: 'Service',
  livreur: 'Livreur',
  admin: 'Administrateur',
};

export const LIBELLES_TYPE_MOUVEMENT = {
  reception: 'Réception',
  vente: 'Vente',
  perte: 'Perte',
  ajustement: 'Ajustement',
  annulation_vente: 'Annulation de vente',
};

export function formaterMontant(valeur) {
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

export function formaterKg(valeur, decimales = 3) {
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

export function formaterDate(valeur) {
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

export function formaterDateHeure(valeur) {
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

export function dateDuJour() {
  return new Date().toISOString().slice(0, 10);
}

export function moisCourant() {
  return new Date().toISOString().slice(0, 7);
}

/**
 * Montant d'une ligne au centime près, avec la même règle que les services
 * (bcmath) : le produit quantité × prix est tronqué au centime avant d'être
 * additionné. Afficher le total calculé autrement ferait apparaître un écart
 * d'un centime entre l'écran et le montant réellement enregistré.
 */
export function montantLigne(quantiteKg, prixKg) {
  const milliemes = Math.round(Number(quantiteKg) * 1000);
  const centimes = Math.round(Number(prixKg) * 100);

  if (!Number.isFinite(milliemes) || !Number.isFinite(centimes)) {
    return 0;
  }

  return Math.floor((milliemes * centimes) / 1000) / 100;
}

/** Somme de lignes, accumulée en centimes pour éviter les dérives flottantes. */
export function totalLignes(lignes) {
  return (
    lignes.reduce(
      (centimes, ligne) =>
        centimes + Math.round(montantLigne(ligne.quantite, ligne.prix) * 100),
      0,
    ) / 100
  );
}
