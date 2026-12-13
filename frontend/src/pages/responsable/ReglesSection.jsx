import { useEffect, useState, type FormEvent } from 'react';
import { marcheApi } from '../../api/marcheApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import { Alerte, Carte, Champ, Chargement } from '../../components/ui';
import {
  classesBoutonPrimaire,
  classesChamp,
} from '../../styles/ui';

interface FormulaireRegles {
  tolerance: string;
  seuilAlerte: string;
  seuilSuspension: string;
  duree: string;
}

export function ReglesSection({ marcheId }: { marcheId: string }) {
  const { donnees, chargement, erreur, recharger } = useRequete(
    `regles-${marcheId}`,
    () => marcheApi.reglesMarche(marcheId),
  );
  const [formulaire, setFormulaire] = useState<FormulaireRegles>({
    tolerance: '2',
    seuilAlerte: '3',
    seuilSuspension: '5',
    duree: '6',
  });
  const [message, setMessage] = useState<string | null>(null);

  useEffect(() => {
    if (donnees) {
      setFormulaire({
        tolerance: donnees.tolerance_poids_pct,
        seuilAlerte: String(donnees.seuil_alerte_strikes),
        seuilSuspension: String(donnees.seuil_suspension_strikes),
        duree: String(donnees.duree_strike_mois),
      });
    }
  }, [donnees]);

  const enregistrer = useAction(() =>
    marcheApi.modifierRegles(marcheId, {
      tolerance_poids_pct: formulaire.tolerance,
      seuil_alerte_strikes: Number(formulaire.seuilAlerte),
      seuil_suspension_strikes: Number(formulaire.seuilSuspension),
      duree_strike_mois: Number(formulaire.duree),
    }),
  );

  async function soumettre(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();
    setMessage(null);
    const resultat = await enregistrer.executer();

    if (resultat) {
      setMessage('Règles du marché mises à jour.');
      recharger();
    }
  }

  return (
    <Carte
      titre="Règles du marché"
      description="Tolérance de poids à la réception, seuils et durée des strikes fournisseurs."
    >
      {erreur ? <Alerte>{erreur}</Alerte> : null}
      {chargement ? <Chargement /> : null}

      <form onSubmit={(evenement) => void soumettre(evenement)} className="mt-3 space-y-4">
        {enregistrer.erreur ? <Alerte>{enregistrer.erreur}</Alerte> : null}
        {message ? <Alerte ton="succes">{message}</Alerte> : null}

        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Champ
            libelle="Tolérance de poids (%)"
            aide="Écart toléré avant qu'un litige ne devienne un strike."
          >
            <input
              type="number"
              min={0}
              max={100}
              step="0.01"
              required
              value={formulaire.tolerance}
              onChange={(evenement) =>
                setFormulaire((precedent) => ({
                  ...precedent,
                  tolerance: evenement.target.value,
                }))
              }
              className={classesChamp}
            />
          </Champ>
          <Champ libelle="Seuil d'alerte" aide="Nombre de strikes actifs déclenchant l'alerte.">
            <input
              type="number"
              min={1}
              required
              value={formulaire.seuilAlerte}
              onChange={(evenement) =>
                setFormulaire((precedent) => ({
                  ...precedent,
                  seuilAlerte: evenement.target.value,
                }))
              }
              className={classesChamp}
            />
          </Champ>
          <Champ libelle="Seuil de suspension" aide="Doit être supérieur au seuil d'alerte.">
            <input
              type="number"
              min={2}
              required
              value={formulaire.seuilSuspension}
              onChange={(evenement) =>
                setFormulaire((precedent) => ({
                  ...precedent,
                  seuilSuspension: evenement.target.value,
                }))
              }
              className={classesChamp}
            />
          </Champ>
          <Champ libelle="Durée d'un strike (mois)">
            <input
              type="number"
              min={1}
              max={24}
              required
              value={formulaire.duree}
              onChange={(evenement) =>
                setFormulaire((precedent) => ({
                  ...precedent,
                  duree: evenement.target.value,
                }))
              }
              className={classesChamp}
            />
          </Champ>
        </div>

        <button
          type="submit"
          disabled={enregistrer.enCours}
          className={classesBoutonPrimaire}
        >
          {enregistrer.enCours ? 'Enregistrement…' : 'Enregistrer les règles'}
        </button>
      </form>
    </Carte>
  );
}
