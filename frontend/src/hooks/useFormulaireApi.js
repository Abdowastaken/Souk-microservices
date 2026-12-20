import { useCallback, useState } from 'react';
import { ErreurApi, erreursDeValidation, messageErreur } from '../api/client';

/**
 * Soumission d'un formulaire vers l'API. En plus du message global, garde les
 * erreurs de validation par champ renvoyées par Laravel (`details`, 422) :
 * { 'client.quartier': ['Le quartier est obligatoire.'] } → erreurs['client.quartier'].
 * Une erreur métier (409…) est exposée dans `conflit` (code et détails) pour
 * que l'écran puisse l'expliquer, par exemple ligne par ligne.
 */
export function useFormulaireApi(action) {
  const [enCours, setEnCours] = useState(false);
  const [erreur, setErreur] = useState(null);
  const [erreurs, setErreurs] = useState({});
  const [conflit, setConflit] = useState(null);

  const executer = useCallback(
    async (...arguments_) => {
      setEnCours(true);
      setErreur(null);
      setErreurs({});
      setConflit(null);

      try {
        return (await action(...arguments_)) ?? true;
      } catch (erreurAction) {
        const validation = erreursDeValidation(erreurAction);

        if (validation) {
          setErreurs(
            Object.fromEntries(Object.entries(validation).map(([champ, messages]) => [champ, [messages].flat()[0]])),
          );
          setErreur(erreurAction.message);
        } else {
          setErreur(messageErreur(erreurAction));
          setConflit(erreurAction instanceof ErreurApi ? erreurAction : null);
        }

        return null;
      } finally {
        setEnCours(false);
      }
    },
    [action],
  );

  return { executer, enCours, erreur, erreurs, conflit };
}
