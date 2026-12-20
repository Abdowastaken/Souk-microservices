import { useEffect, useRef } from 'react';

/**
 * Relance `recharger` à intervalle régulier tant que `actif` est vrai, et
 * seulement quand l'onglet est visible (pas de requêtes dans un onglet caché).
 */
export function useActualisation(actif, recharger, intervalleMs) {
  const rappel = useRef(recharger);
  rappel.current = recharger;

  useEffect(() => {
    if (!actif) {
      return undefined;
    }

    const minuteur = window.setInterval(() => {
      if (document.visibilityState === 'visible') {
        rappel.current();
      }
    }, intervalleMs);

    return () => window.clearInterval(minuteur);
  }, [actif, intervalleMs]);
}
