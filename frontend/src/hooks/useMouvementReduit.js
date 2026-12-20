import { useSyncExternalStore } from 'react';

const REQUETE = '(prefers-reduced-motion: reduce)';

function abonner(rappel) {
  const media = window.matchMedia(REQUETE);
  media.addEventListener('change', rappel);

  return () => media.removeEventListener('change', rappel);
}

/** Vrai quand l'utilisateur demande moins d'animations (prefers-reduced-motion). */
export function useMouvementReduit() {
  return useSyncExternalStore(abonner, () => window.matchMedia(REQUETE).matches, () => false);
}
