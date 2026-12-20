import { useMemo } from 'react';

const NOMBRE_COULEURS = 6;

/**
 * Couleurs des graphiques lues dans les variables CSS de theme.css
 * (--color-graphe-1 … 6, grille, texte) : aucune couleur n'est écrite ici.
 * Recharts a besoin de valeurs résolues pour ses attributs SVG.
 */
export function usePaletteGraphe() {
  return useMemo(() => {
    const styles = getComputedStyle(document.documentElement);
    const lire = (nom) => styles.getPropertyValue(nom).trim();

    return {
      serie: Array.from({ length: NOMBRE_COULEURS }, (_, i) => lire(`--color-graphe-${i + 1}`)),
      grille: lire('--color-graphe-grille'),
      texte: lire('--color-graphe-texte'),
    };
  }, []);
}
