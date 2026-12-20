export const LIBELLES_ROLE = {
  admin: 'Administrateur',
  responsable: 'Responsable de marché',
  marchand: 'Marchand',
  fournisseur: 'Fournisseur',
  client: 'Client',
  livreur: 'Livreur',
};

export const LIBELLES_SEXE = {
  homme: 'Homme',
  femme: 'Femme',
};

export const LIBELLES_MODE_RECEPTION = {
  livraison: 'Livraison à domicile',
  retrait: 'Retrait au marché',
};

export const LIBELLES_CANAL_DECOUVERTE = {
  bouche_a_oreille: 'Bouche-à-oreille',
  reseaux_sociaux: 'Réseaux sociaux',
  publicite: 'Publicité',
  autre: 'Autre',
};

export const LIBELLES_VEHICULE = {
  velo: 'Vélo',
  moto: 'Moto',
};

export const LIBELLES_CATEGORIE = {
  legume: 'Légumes',
  fruit: 'Fruits',
  autre: 'Autres',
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

/** Commandes des clients finaux (commandes_client), distinctes du circuit de gros. */
export const LIBELLES_STATUT_COMMANDE_CLIENT = {
  en_attente: 'En attente du marchand',
  acceptee: 'Acceptée',
  refusee: 'Refusée',
  en_preparation: 'En préparation',
  prete_a_recuperer: 'Prête à récupérer',
  prete_a_livrer: 'Prête, en attente du livreur',
  en_livraison: 'En livraison',
  livree: 'Livrée',
  retiree: 'Retirée',
  annulee: 'Annulée',
};

export const LIBELLES_DECISION_STOCK = {
  non_applicable: 'Sans objet',
  en_attente: 'Décision de stock requise',
  remis_en_stock: 'Remise en stock',
  perte: 'Déclarée perdue',
};

/** Auteur d'une étape de l'historique d'une commande client. */
export const LIBELLES_ACTEUR = {
  client: 'le client',
  marchand: 'le marchand',
  admin: 'un administrateur',
  responsable: 'le responsable',
  systeme: 'le service de livraison',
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
  a_affecter: 'Recherche d’un livreur',
  acceptee: 'Acceptée',
  en_cours: 'En cours',
  livree: 'Livrée',
  echec: 'Échec',
  annulee: 'Annulée',
};

/** Étape de livraison (commandes_client.livraison_etape et livraison.etape). */
export const LIBELLES_ETAPE_LIVRAISON = {
  recherche: 'Recherche d’un livreur',
  sans_livreur: 'Aucun livreur disponible',
  vers_marche: 'Livreur en route vers le marché',
  vers_client: 'En livraison',
  arrive: 'Livreur arrivé chez le client',
  livree: 'Livrée',
  echec: 'Livraison échouée',
  annulee: 'Annulée',
};

export const LIBELLES_ACTEUR_LIVRAISON = {
  systeme: 'Système',
  service: 'Service',
  livreur: 'Livreur',
  marchand: 'Marchand',
  admin: 'Administrateur',
};

export const LIBELLES_TYPE_MOUVEMENT = {
  reception: 'Réception',
  vente: 'Vente',
  perte: 'Perte',
  ajustement: 'Ajustement',
  annulation_vente: 'Annulation de vente',
  reservation_client: 'Réservation (commande client)',
  liberation_client: 'Remise en vente (commande client)',
};

export function formaterMontant(valeur) {
  if (valeur === null || valeur === undefined || valeur === '') {
    return '—';
  }

  const nombre = Number(valeur);

  if (Number.isNaN(nombre)) {
    return String(valeur);
  }

  return new Intl.NumberFormat('fr-MA', {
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

  return new Intl.NumberFormat('fr-MA', {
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

  return new Intl.DateTimeFormat('fr-MA', {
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

  return new Intl.DateTimeFormat('fr-MA', {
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

const FORMAT_ENTIER = new Intl.NumberFormat('fr-MA', { maximumFractionDigits: 0 });
const FORMAT_DECIMAL = new Intl.NumberFormat('fr-MA', { maximumFractionDigits: 2 });
const FORMAT_COMPACT = new Intl.NumberFormat('fr-MA', { notation: 'compact', maximumFractionDigits: 1 });
const FORMAT_MOIS = new Intl.DateTimeFormat('fr-MA', { month: 'short', year: '2-digit' });
const FORMAT_MOIS_LONG = new Intl.DateTimeFormat('fr-MA', { month: 'long', year: 'numeric' });

function enNombre(valeur) {
  const nombre = Number(valeur);

  return Number.isFinite(nombre) ? nombre : 0;
}

/** Nombre au format marocain (séparateur de milliers « . », décimales « , »). */
export function formaterNombre(valeur, decimales) {
  const nombre = enNombre(valeur);

  if (decimales === undefined) {
    return Number.isInteger(nombre) ? FORMAT_ENTIER.format(nombre) : FORMAT_DECIMAL.format(nombre);
  }

  return new Intl.NumberFormat('fr-MA', {
    minimumFractionDigits: decimales,
    maximumFractionDigits: decimales,
  }).format(nombre);
}

export function formaterCompact(valeur) {
  return FORMAT_COMPACT.format(enNombre(valeur));
}

/** Montant en dirhams : « 14.321 DH » ou, avec décimales, « 14.321,50 DH ». */
export function formaterDH(valeur, decimales = 0) {
  return `${formaterNombre(valeur, decimales)} DH`;
}

export function formaterPrixKg(valeur) {
  return valeur === null || valeur === undefined ? '—' : `${formaterNombre(valeur, 2)} DH/kg`;
}

/** Libellé de mois renvoyé par les endpoints de statistiques (« 2026-07 » → « juil. 26 »). */
export function formaterMois(cle, long = false) {
  const [annee, mois] = String(cle).split('-').map(Number);

  if (!annee || !mois) {
    return String(cle);
  }

  return (long ? FORMAT_MOIS_LONG : FORMAT_MOIS).format(new Date(annee, mois - 1, 1));
}

const FORMAT_KM = new Intl.NumberFormat('fr-MA', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
const FORMAT_COORDONNEE = new Intl.NumberFormat('fr-MA', { minimumFractionDigits: 6, maximumFractionDigits: 6 });

/** Nombre fourni par l'API, ou null s'il est absent (jamais 0 par défaut). */
function nombreOuNull(valeur) {
  if (valeur === null || valeur === undefined || valeur === '') {
    return null;
  }

  const nombre = Number(valeur);

  return Number.isFinite(nombre) ? nombre : null;
}

/** Distance en mètres renvoyée par l'API : « 450 m » ou « 2,4 km ». */
export function formaterDistance(metres) {
  const nombre = nombreOuNull(metres);

  if (nombre === null) {
    return '—';
  }

  return nombre < 1000 ? `${FORMAT_ENTIER.format(Math.round(nombre))} m` : `${FORMAT_KM.format(nombre / 1000)} km`;
}

/** Durée en secondes (OSRM) : « 4 min » ou « 1 h 05 ». */
export function formaterDuree(secondes) {
  const nombre = nombreOuNull(secondes);

  if (nombre === null) {
    return '—';
  }

  const minutes = Math.max(1, Math.round(nombre / 60));

  return minutes < 60 ? `${minutes} min` : `${Math.floor(minutes / 60)} h ${String(minutes % 60).padStart(2, '0')}`;
}

/** Compte à rebours en secondes : « 0:27 », « 9:05 ». */
export function formaterCompteARebours(secondes) {
  const total = Math.max(0, Math.ceil(secondes));

  return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
}

export function formaterCoordonnee(valeur) {
  const nombre = nombreOuNull(valeur);

  return nombre === null ? '—' : FORMAT_COORDONNEE.format(nombre);
}
