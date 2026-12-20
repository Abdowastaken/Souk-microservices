/**
 * Lecture des réponses des endpoints de statistiques :
 * { periode: { debut, fin }, series: { nom: [{ libelle, valeur }] }, totaux: { nom: n } }.
 * Ces fonctions ne fabriquent aucune valeur : elles réorganisent celles de l'API.
 */

export const CHOIX_MOIS = [3, 6, 12, 24];
export const MOIS_PAR_DEFAUT = 6;

export function lireSerie(stats, nom) {
  return stats?.series?.[nom] ?? [];
}

export function lireTotal(stats, nom) {
  return stats?.totaux?.[nom] ?? 0;
}

/** Vide : aucune entrée, ou toutes les valeurs à zéro. */
export function estSerieVide(serie) {
  return !serie.length || serie.every((point) => !Number(point.valeur));
}

export function sontSeriesVides(...series) {
  return series.every(estSerieVide);
}

/** Variation en % du dernier mois par rapport au précédent (null si non calculable). */
export function variationMensuelle(serie) {
  if (serie.length < 2) {
    return null;
  }

  const dernier = Number(serie.at(-1).valeur);
  const precedent = Number(serie.at(-2).valeur);

  return precedent ? ((dernier - precedent) / Math.abs(precedent)) * 100 : null;
}

/** Plusieurs séries mensuelles → lignes { libelle, [nom]: valeur } pour recharts. */
export function fusionnerSeries(stats, noms) {
  const lignes = new Map();

  for (const nom of noms) {
    for (const point of lireSerie(stats, nom)) {
      const ligne = lignes.get(point.libelle) ?? { libelle: point.libelle };
      ligne[nom] = Number(point.valeur);
      lignes.set(point.libelle, ligne);
    }
  }

  return [...lignes.values()];
}

/** Traduit les libellés techniques (statuts, rôles…) sans toucher aux valeurs. */
export function traduireLibelles(serie, libelles = {}) {
  return serie.map((point) => ({ ...point, cle: point.libelle, libelle: libelles[point.libelle] ?? point.libelle }));
}
