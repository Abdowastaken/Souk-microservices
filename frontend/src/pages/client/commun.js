/** Constantes partagées par les écrans de l'espace client (panier, commandes). */

export const TON_STATUT_COMMANDE = {
  en_attente: 'alerte',
  acceptee: 'info',
  refusee: 'neutre',
  en_preparation: 'info',
  en_livraison: 'info',
  prete_a_recuperer: 'info',
  livree: 'succes',
  receptionnee: 'succes',
  litige: 'danger',
  annulee: 'neutre',
};

export const TON_QUALITE = {
  extra: 'alerte',
  premiere: 'succes',
  deuxieme: 'neutre',
};

/** Étapes de suivi affichées au client, selon le mode de livraison. */
export function etapesSuivi(modeLivraison) {
  return [
    { cle: 'en_attente', libelle: 'Commande envoyée' },
    { cle: 'acceptee', libelle: 'Acceptée par le fournisseur' },
    { cle: 'en_preparation', libelle: 'En préparation' },
    modeLivraison === 'retrait'
      ? { cle: 'prete_a_recuperer', libelle: 'Prête à récupérer' }
      : { cle: 'en_livraison', libelle: 'En livraison' },
    { cle: 'livree', libelle: 'Livrée' },
  ];
}

const ORDRE = {
  en_attente: 0,
  acceptee: 1,
  en_preparation: 2,
  en_livraison: 3,
  prete_a_recuperer: 3,
  livree: 4,
  receptionnee: 4,
  litige: 4,
};

/** Index de l'étape atteinte, ou -1 si la commande est refusée / annulée. */
export function indexEtape(statut) {
  return ORDRE[statut] ?? -1;
}

export const STATUTS_ANNULABLES_CLIENT = ['en_attente'];

export const OPTIONS_STATUT = [
  ['', 'Tous les statuts'],
  ['en_attente', 'En attente'],
  ['acceptee', 'Acceptée'],
  ['en_preparation', 'En préparation'],
  ['en_livraison', 'En livraison'],
  ['prete_a_recuperer', 'Prête à récupérer'],
  ['livree', 'Livrée'],
  ['refusee', 'Refusée'],
  ['annulee', 'Annulée'],
];
