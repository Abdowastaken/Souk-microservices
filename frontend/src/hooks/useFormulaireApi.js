import { useCallback, useState } from 'react';
import { ErreurApi, messageErreur } from '../api/client';

/**
 * Soumission d'un formulaire vers l'API. En plus du message global, garde les
 * erreurs de validation par champ renvoyées par Laravel (`details`, 422) :
 * { 'client.quartier': ['Le quartier est obligatoire.'] } → erreurs['client.quartier'].
 */
export function useFormulaireApi(action) {
  const [enCours, setEnCours] = useState(false);
  const [erreur, setErreur] = useState(null);
  const [erreurs, setErreurs] = useState({});

  const executer = useCallback(
    async (...arguments_) => {
      setEnCours(true);
      setErreur(null);
      setErreurs({});

      try {
        return (await action(...arguments_)) ?? true;
      } catch (erreurAction) {
        if (erreurAction instanceof ErreurApi && erreurAction.details) {
          setErreurs(
            Object.fromEntries(Object.entries(erreurAction.details).map(([champ, messages]) => [champ, [messages].flat()[0]])),
          );
          setErreur(erreurAction.message);
        } else {
          setErreur(messageErreur(erreurAction));
        }

        return null;
      } finally {
        setEnCours(false);
      }
    },
    [action],
  );

  return { executer, enCours, erreur, erreurs };
}
