import { useEffect, useState } from 'react';

/**
 * Position GPS du navigateur (watchPosition, haute précision) tant que `actif`
 * est vrai. Contexte non sécurisé (HTTP hors localhost), navigateur sans
 * géolocalisation ou permission refusée : `erreur` l'explique et
 * `utilisable` vaut false.
 *
 * erreur : 'non_securise' | 'non_supporte' | 'refusee' | 'indisponible' | null
 */
function diagnostic() {
  if (typeof window === 'undefined' || !window.isSecureContext) {
    return 'non_securise';
  }

  return 'geolocation' in navigator ? null : 'non_supporte';
}

export function useGeolocalisation(actif) {
  const [position, setPosition] = useState(null);
  const [erreur, setErreur] = useState(diagnostic);
  const [refusee, setRefusee] = useState(false);

  // Permission déjà refusée : l'interrupteur est désactivé avant tout essai.
  useEffect(() => {
    if (diagnostic() || !navigator.permissions?.query) {
      return undefined;
    }

    let statut = null;
    const changement = () => setRefusee(statut?.state === 'denied');

    navigator.permissions
      .query({ name: 'geolocation' })
      .then((resultat) => {
        statut = resultat;
        changement();
        resultat.addEventListener?.('change', changement);
      })
      .catch(() => {});

    return () => statut?.removeEventListener?.('change', changement);
  }, []);

  useEffect(() => {
    const blocage = diagnostic();

    if (!actif || blocage) {
      return undefined;
    }

    const id = navigator.geolocation.watchPosition(
      ({ coords }) => {
        setErreur(null);
        setRefusee(false);
        setPosition({
          latitude: coords.latitude,
          longitude: coords.longitude,
          precision_m: Math.max(1, Math.round(coords.accuracy)),
          recue_le: Date.now(),
        });
      },
      (echec) => {
        if (echec.code === echec.PERMISSION_DENIED) {
          setRefusee(true);
          setErreur('refusee');
        } else {
          setErreur('indisponible');
        }
      },
      { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 },
    );

    return () => navigator.geolocation.clearWatch(id);
  }, [actif]);

  const blocage = diagnostic() ?? (refusee ? 'refusee' : null);

  return {
    position,
    erreur: blocage ?? erreur,
    utilisable: blocage === null,
  };
}
