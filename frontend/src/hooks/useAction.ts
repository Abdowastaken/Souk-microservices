import { useCallback, useState } from 'react';
import { messageErreur } from '../api/client';

/**
 * Exécution d'une action de mutation (POST/PUT) avec état d'attente et
 * message d'erreur exploitable. L'action ne lève jamais : le résultat vaut
 * `null` en cas d'échec, la page affiche `erreur`.
 */
export function useAction<Arguments extends unknown[], Resultat>(
  action: (...arguments_: Arguments) => Promise<Resultat>,
) {
  const [enCours, setEnCours] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);
  const [succes, setSucces] = useState<string | null>(null);

  const executer = useCallback(
    async (...arguments_: Arguments): Promise<Resultat | null> => {
      setEnCours(true);
      setErreur(null);
      setSucces(null);

      try {
        return await action(...arguments_);
      } catch (erreurAction) {
        setErreur(messageErreur(erreurAction));
        return null;
      } finally {
        setEnCours(false);
      }
    },
    [action],
  );

  return {
    executer,
    enCours,
    erreur,
    succes,
    definirSucces: setSucces,
    reinitialiser: () => {
      setErreur(null);
      setSucces(null);
    },
  };
}
