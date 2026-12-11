import { useCallback, useEffect, useRef, useState } from 'react';
import { messageErreur } from '../api/client';

interface EtatRequete<T> {
  donnees: T | null;
  chargement: boolean;
  erreur: string | null;
}

/**
 * Chargement d'une ressource avec annulation automatique.
 * `cle` identifie les paramètres : changer la clé relance la requête.
 */
export function useRequete<T>(
  cle: string,
  chargeur: (signal: AbortSignal) => Promise<T>,
) {
  const chargeurRef = useRef(chargeur);
  chargeurRef.current = chargeur;

  const [etat, setEtat] = useState<EtatRequete<T>>({
    donnees: null,
    chargement: true,
    erreur: null,
  });
  const [version, setVersion] = useState(0);

  const recharger = useCallback(() => {
    setVersion((valeur) => valeur + 1);
  }, []);

  useEffect(() => {
    const controleur = new AbortController();
    let monte = true;

    setEtat((precedent) => ({
      ...precedent,
      chargement: true,
      erreur: null,
    }));

    chargeurRef
      .current(controleur.signal)
      .then((donnees) => {
        if (monte && !controleur.signal.aborted) {
          setEtat({ donnees, chargement: false, erreur: null });
        }
      })
      .catch((erreur: unknown) => {
        if (monte && !controleur.signal.aborted) {
          setEtat((precedent) => ({
            ...precedent,
            chargement: false,
            erreur: messageErreur(erreur),
          }));
        }
      });

    return () => {
      monte = false;
      controleur.abort();
    };
  }, [cle, version]);

  return {
    donnees: etat.donnees,
    chargement: etat.chargement,
    erreur: etat.erreur,
    recharger,
  };
}
