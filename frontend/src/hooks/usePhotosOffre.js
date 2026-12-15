import { useMemo, useSyncExternalStore } from 'react';
import { EVENEMENT_PHOTOS, analyserPhotos, lireBrut } from '../services/photosOffres';

function abonner(rappel) {
  window.addEventListener(EVENEMENT_PHOTOS, rappel);
  window.addEventListener('storage', rappel);

  return () => {
    window.removeEventListener(EVENEMENT_PHOTOS, rappel);
    window.removeEventListener('storage', rappel);
  };
}

/** Photos téléversées pour une offre ; se met à jour en direct (même onglet ou autre onglet). */
export function usePhotosOffre(offreId) {
  const brut = useSyncExternalStore(
    abonner,
    () => (offreId ? lireBrut(offreId) : null),
    () => null,
  );

  return useMemo(() => analyserPhotos(brut), [brut]);
}
