/** Couleurs des graphiques : mêmes teintes que le thème Souk (theme.css). */
export const COULEURS = {
  vert: '#487d26',
  vertVif: '#5f9a33',
  vertClair: '#7fb64d',
  vertPale: '#c9e1a9',
  orange: '#f2711a',
  orangeClair: '#ff8f3a',
  tomate: '#e63b2e',
  ambre: '#f5b53a',
  bleu: '#3b82f6',
  encre: '#968f7c',
  encrePale: '#ddd7c8',
  grille: '#efebe0',
  texte: '#756f5e',
};

export const SERIE = [
  COULEURS.vert,
  COULEURS.orangeClair,
  COULEURS.vertClair,
  COULEURS.tomate,
  COULEURS.ambre,
  COULEURS.bleu,
  COULEURS.encre,
];

export const COULEUR_STATUT_COMMANDE = {
  en_attente: COULEURS.ambre,
  acceptee: COULEURS.vertClair,
  refusee: COULEURS.tomate,
  en_preparation: COULEURS.bleu,
  en_livraison: COULEURS.orangeClair,
  prete_a_recuperer: COULEURS.orange,
  livree: COULEURS.vertVif,
  receptionnee: COULEURS.vert,
  litige: '#a21caf',
  annulee: COULEURS.encre,
};

export const COULEUR_QUALITE = {
  extra: COULEURS.orangeClair,
  premiere: COULEURS.vert,
  deuxieme: COULEURS.encre,
};
