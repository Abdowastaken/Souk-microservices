/**
 * Formatage d'affichage (montants en DH, quantités en kg, nombres).
 * Règles partagées : espace ASCII comme séparateur de milliers, virgule
 * décimale. Les montants ont toujours 2 décimales ; les quantités gardent
 * jusqu'à 3 décimales non nulles. Aucun calcul métier ici.
 */

const SEPARATEUR_MILLIERS = ' ';

function grouperEntier(entier) {
  return entier.replace(/\B(?=(\d{3})+(?!\d))/g, SEPARATEUR_MILLIERS);
}

function lireNombre(valeur) {
  if (valeur === null || valeur === undefined || valeur === '') {
    return null;
  }

  const nombre = Number(valeur);

  return Number.isFinite(nombre) ? nombre : undefined;
}

function formaterFixe(nombre, decimalesMin, decimalesMax) {
  const negatif = nombre < 0;
  const [entier, decimales = ''] = Math.abs(nombre).toFixed(decimalesMax).split('.');
  const decimalesGardees = decimales.replace(/0+$/, '');
  const decimalesFinales =
    decimalesGardees.length < decimalesMin
      ? decimalesGardees.padEnd(decimalesMin, '0')
      : decimalesGardees;

  return `${negatif && (Number(entier) !== 0 || decimalesFinales !== '') ? '-' : ''}${grouperEntier(entier)}${
    decimalesFinales ? `,${decimalesFinales}` : ''
  }`;
}

/** Montant numérique (sans unité) : 2 décimales, espace ASCII pour les milliers. */
export function formaterMontant(valeur) {
  const nombre = lireNombre(valeur);

  if (nombre === null) {
    return '—';
  }

  if (nombre === undefined) {
    return String(valeur);
  }

  return formaterFixe(nombre, 2, 2);
}

/** Montant en dirhams : « 1 250,00 DH ». */
export function formaterDH(valeur) {
  const montant = formaterMontant(valeur);

  return montant === '—' ? montant : `${montant} DH`;
}

/** Quantité (sans unité) : jusqu'à `decimalesMax` décimales non nulles, zéros retirés. */
export function formaterQuantite(valeur, decimalesMax = 3) {
  const nombre = lireNombre(valeur);

  if (nombre === null) {
    return '—';
  }

  if (nombre === undefined) {
    return String(valeur);
  }

  const maximum = Math.min(3, Math.max(0, decimalesMax));

  return formaterFixe(nombre, 0, maximum);
}

/** Pourcentage lisible : « 25 % » ou « 12,5 % ». */
export function formaterPourcentage(valeur) {
  const quantite = formaterQuantite(valeur, 2);

  return quantite === '—' ? quantite : `${quantite} %`;
}

/**
 * Nombre générique : sans `decimales`, entier sans décimales et décimal sinon
 * (2 décimales max) ; avec `decimales`, nombre fixe de décimales.
 */
export function formaterNombre(valeur, decimales) {
  const nombre = Number(valeur);
  const sur = Number.isFinite(nombre) ? nombre : 0;

  if (decimales === undefined) {
    return Number.isInteger(sur) ? formaterFixe(sur, 0, 0) : formaterFixe(sur, 0, 2);
  }

  return formaterFixe(sur, decimales, decimales);
}
