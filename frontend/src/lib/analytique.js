/**
 * Calculs des tableaux de bord : tout est dérivé des réponses existantes de l'API
 * (commandes, stocks, loyers…). Aucune route supplémentaire n'est nécessaire.
 */

export const num = (valeur) => {
  const n = Number(valeur);

  return Number.isFinite(n) ? n : 0;
};

/** Une commande compte dans le chiffre d'affaires dès que le fournisseur l'a acceptée. */
export const STATUTS_VALORISES = [
  'acceptee',
  'en_preparation',
  'en_livraison',
  'prete_a_recuperer',
  'livree',
  'receptionnee',
  'litige',
];

export const estValorisee = (commande) => STATUTS_VALORISES.includes(commande.statut);

export const montantCommande = (commande) => num(commande.montant_total);

export const volumeCommande = (commande) =>
  (commande.lignes ?? []).reduce((total, ligne) => total + num(ligne.quantite_kg), 0);

export const resteAPayer = (commande) =>
  estValorisee(commande) ? Math.max(0, montantCommande(commande) - num(commande.montant_paye)) : 0;

export const PERIODES = [
  { cle: '7j', libelle: '7 jours', jours: 7 },
  { cle: '30j', libelle: '30 jours', jours: 30 },
  { cle: '90j', libelle: '90 jours', jours: 90 },
  { cle: '12m', libelle: '12 mois', jours: 365 },
];

const JOUR = 86_400_000;

function debutJournee(date) {
  const d = new Date(date);
  d.setHours(0, 0, 0, 0);

  return d;
}

/** Sépare les éléments en « période courante » et « période précédente » de même durée. */
export function parPeriode(elements, lireDate, jours, maintenant = new Date()) {
  const fin = debutJournee(maintenant).getTime() + JOUR;
  const debut = fin - jours * JOUR;
  const debutPrecedent = debut - jours * JOUR;
  const actuel = [];
  const precedent = [];

  for (const element of elements) {
    const t = new Date(lireDate(element)).getTime();

    if (Number.isNaN(t)) {
      continue;
    }
    if (t >= debut && t < fin) {
      actuel.push(element);
    } else if (t >= debutPrecedent && t < debut) {
      precedent.push(element);
    }
  }

  return { actuel, precedent, debut, fin };
}

export function variation(actuel, precedent) {
  if (!precedent) {
    return actuel ? null : 0;
  }

  return ((actuel - precedent) / Math.abs(precedent)) * 100;
}

const MOIS_COURTS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

function pad(n) {
  return String(n).padStart(2, '0');
}

function granularite(jours) {
  if (jours <= 31) {
    return 'jour';
  }

  return jours <= 120 ? 'semaine' : 'mois';
}

function debutBucket(t, mode) {
  const d = new Date(t);
  d.setHours(0, 0, 0, 0);

  if (mode === 'semaine') {
    const decalage = (d.getDay() + 6) % 7;
    d.setDate(d.getDate() - decalage);
  } else if (mode === 'mois') {
    d.setDate(1);
  }

  return d.getTime();
}

function suivant(t, mode) {
  const d = new Date(t);

  if (mode === 'jour') {
    d.setDate(d.getDate() + 1);
  } else if (mode === 'semaine') {
    d.setDate(d.getDate() + 7);
  } else {
    d.setMonth(d.getMonth() + 1);
  }

  return d.getTime();
}

function etiquette(t, mode) {
  const d = new Date(t);

  return mode === 'mois'
    ? `${MOIS_COURTS[d.getMonth()]} ${String(d.getFullYear()).slice(2)}`
    : `${pad(d.getDate())}/${pad(d.getMonth() + 1)}`;
}

/**
 * Série temporelle continue (les périodes sans activité valent 0, ce qui évite les
 * courbes « trouées »). `valeurs(lot)` calcule les mesures d'un intervalle.
 */
export function serieTemporelle(elements, lireDate, jours, valeurs, maintenant = new Date()) {
  const mode = granularite(jours);
  const fin = debutJournee(maintenant).getTime() + JOUR;
  const debut = debutBucket(fin - jours * JOUR, mode);
  const lots = new Map();

  for (let t = debut; t < fin; t = suivant(t, mode)) {
    lots.set(t, []);
  }

  for (const element of elements) {
    const brut = new Date(lireDate(element)).getTime();

    if (Number.isNaN(brut) || brut < debut || brut >= fin) {
      continue;
    }

    lots.get(debutBucket(brut, mode))?.push(element);
  }

  return [...lots.entries()].map(([t, lot]) => ({
    t,
    libelle: etiquette(t, mode),
    ...valeurs(lot),
  }));
}

export function sommer(elements, lire) {
  return elements.reduce((total, element) => total + num(lire(element)), 0);
}

/** Regroupe et additionne : { cle → total }, trié par total décroissant. */
export function sommerPar(elements, lireCle, lireValeur, limite = Infinity) {
  const cumul = new Map();

  for (const element of elements) {
    const cle = lireCle(element);
    cumul.set(cle, (cumul.get(cle) ?? 0) + num(lireValeur(element)));
  }

  return [...cumul.entries()]
    .map(([cle, valeur]) => ({ cle, valeur }))
    .sort((a, b) => b.valeur - a.valeur)
    .slice(0, limite);
}

export function compterPar(elements, lireCle) {
  return sommerPar(elements, lireCle, () => 1);
}

/** Lignes de commande à plat, avec la date de leur commande. */
export function lignesDeCommandes(commandes) {
  return commandes.flatMap((commande) =>
    (commande.lignes ?? []).map((ligne) => ({ ...ligne, commande })),
  );
}

/** Grille calendrier (semaines × jours) du nombre d'événements : carte de chaleur. */
export function grilleActivite(elements, lireDate, semaines = 12, maintenant = new Date()) {
  const aujourdhui = debutJournee(maintenant).getTime();
  const lundiCourant = debutBucket(aujourdhui, 'semaine');
  const debut = lundiCourant - (semaines - 1) * 7 * JOUR;
  const compte = new Map();

  for (const element of elements) {
    const t = debutJournee(lireDate(element)).getTime();

    if (!Number.isNaN(t) && t >= debut && t <= aujourdhui) {
      compte.set(t, (compte.get(t) ?? 0) + 1);
    }
  }

  const colonnes = [];
  let max = 0;

  for (let s = 0; s < semaines; s += 1) {
    const jour = [];

    for (let j = 0; j < 7; j += 1) {
      const t = debut + (s * 7 + j) * JOUR;
      const valeur = t > aujourdhui ? null : (compte.get(t) ?? 0);
      max = Math.max(max, valeur ?? 0);
      jour.push({ t, valeur });
    }

    colonnes.push(jour);
  }

  return { colonnes, max };
}

const compact = new Intl.NumberFormat('fr-FR', { notation: 'compact', maximumFractionDigits: 1 });
const entier = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 });

export const formaterCompact = (valeur) => compact.format(num(valeur));
export const formaterEntier = (valeur) => entier.format(num(valeur));
export const formaterDH = (valeur) => `${entier.format(num(valeur))} DH`;
export const formaterPourcent = (valeur, decimales = 0) =>
  `${num(valeur).toFixed(decimales).replace('.', ',')} %`;

export function pourcentage(partie, total) {
  return total > 0 ? (num(partie) / total) * 100 : 0;
}

/** Identifiant court et lisible pour les graphiques quand le nom n'est pas disponible. */
export const libelleMarche = (id) => `Marché #${id}`;
