import { useState, type FormEvent } from 'react';
import { marcheApi } from '../../api/marcheApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import type { Boutique, DonneesBoutique, StatutBoutique } from '../../types/marche';
import { LIBELLES_STATUT_BOUTIQUE, formaterMontant } from '../../i18n/libelles';
import { Alerte, Badge, Carte, Champ, Chargement, EtatVide } from '../../components/ui';
import {
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesChamp,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

interface FormulaireBoutique {
  numero: string;
  nomCommerce: string;
  loyer: string;
  marchandId: string;
  statut: StatutBoutique;
}

const FORMULAIRE_VIDE: FormulaireBoutique = {
  numero: '',
  nomCommerce: '',
  loyer: '0.00',
  marchandId: '',
  statut: 'libre',
};

export function BoutiquesSection({ marcheId }: { marcheId: string }) {
  const { donnees, chargement, erreur, recharger } = useRequete(
    `boutiques-${marcheId}`,
    () => marcheApi.listerBoutiques(marcheId),
  );
  const [formulaire, setFormulaire] = useState<FormulaireBoutique>(FORMULAIRE_VIDE);
  const [edition, setEdition] = useState<Boutique | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  const enregistrer = useAction(
    async (id: string | null, donneesBoutique: DonneesBoutique) =>
      id
        ? marcheApi.modifierBoutique(id, donneesBoutique)
        : marcheApi.creerBoutique(marcheId, donneesBoutique),
  );

  function modifier<Cle extends keyof FormulaireBoutique>(
    champ: Cle,
    valeur: FormulaireBoutique[Cle],
  ) {
    setFormulaire((precedent) => ({ ...precedent, [champ]: valeur }));
  }

  function editer(boutique: Boutique) {
    setEdition(boutique);
    setFormulaire({
      numero: boutique.numero,
      nomCommerce: boutique.nom_commerce ?? '',
      loyer: boutique.loyer_mensuel,
      marchandId: boutique.marchand_id ?? '',
      statut: boutique.statut,
    });
    setMessage(null);
  }

  function reinitialiser() {
    setEdition(null);
    setFormulaire(FORMULAIRE_VIDE);
  }

  async function soumettre(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();
    setMessage(null);

    const donneesBoutique: DonneesBoutique = {
      numero: formulaire.numero,
      nom_commerce: formulaire.nomCommerce || undefined,
      loyer_mensuel: formulaire.loyer,
      marchand_id: formulaire.marchandId === '' ? null : formulaire.marchandId,
      statut: formulaire.statut,
    };

    const resultat = await enregistrer.executer(edition?.id ?? null, donneesBoutique);

    if (resultat) {
      setMessage(edition ? 'Boutique mise à jour.' : 'Boutique créée.');
      reinitialiser();
      recharger();
    }
  }

  async function liberer(boutique: Boutique) {
    setMessage(null);
    const resultat = await enregistrer.executer(boutique.id, {
      marchand_id: null,
      statut: 'libre',
    });

    if (resultat) {
      setMessage('Boutique libérée.');
      recharger();
    }
  }

  const boutiques = donnees ?? [];

  return (
    <div className="space-y-5">
      <Carte
        titre={edition ? `Modifier la boutique ${edition.numero}` : 'Créer une boutique'}
        description="Affectez un marchand par son identifiant : la boutique passe automatiquement en « occupée »."
      >
        <form onSubmit={(evenement) => void soumettre(evenement)} className="space-y-4">
          {enregistrer.erreur ? <Alerte>{enregistrer.erreur}</Alerte> : null}
          {message ? <Alerte ton="succes">{message}</Alerte> : null}

          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <Champ libelle="Numéro">
              <input
                required
                value={formulaire.numero}
                onChange={(evenement) => modifier('numero', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Nom commercial">
              <input
                value={formulaire.nomCommerce}
                onChange={(evenement) => modifier('nomCommerce', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Loyer mensuel">
              <input
                type="number"
                min={0}
                step="0.01"
                required
                value={formulaire.loyer}
                onChange={(evenement) => modifier('loyer', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="ID marchand" aide="Laisser vide pour une boutique libre.">
              <input
                type="number"
                min={1}
                value={formulaire.marchandId}
                onChange={(evenement) => {
                  modifier('marchandId', evenement.target.value);
                  modifier(
                    'statut',
                    evenement.target.value ? 'occupee' : 'libre',
                  );
                }}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Statut">
              <select
                value={formulaire.statut}
                onChange={(evenement) =>
                  modifier('statut', evenement.target.value as StatutBoutique)
                }
                className={classesChamp}
              >
                <option value="libre">Libre</option>
                <option value="occupee">Occupée</option>
              </select>
            </Champ>
          </div>

          <div className="flex flex-wrap gap-2">
            <button
              type="submit"
              disabled={enregistrer.enCours}
              className={classesBoutonPrimaire}
            >
              {enregistrer.enCours
                ? 'Enregistrement…'
                : edition
                  ? 'Enregistrer'
                  : 'Créer la boutique'}
            </button>
            {edition ? (
              <button
                type="button"
                onClick={reinitialiser}
                className={classesBoutonSecondaire}
              >
                Annuler
              </button>
            ) : null}
          </div>
        </form>
      </Carte>

      <Carte titre="Boutiques du marché">
        {erreur ? <Alerte>{erreur}</Alerte> : null}
        {chargement ? <Chargement /> : null}
        {!chargement && boutiques.length === 0 ? (
          <EtatVide>Aucune boutique.</EtatVide>
        ) : null}

        {boutiques.length > 0 ? (
          <div className="overflow-x-auto">
            <table className={classesTableau}>
              <thead>
                <tr>
                  <th className={classesTh}>Numéro</th>
                  <th className={classesTh}>Commerce</th>
                  <th className={classesTh}>Marchand</th>
                  <th className={classesTh}>Loyer</th>
                  <th className={classesTh}>Statut</th>
                  <th className={classesTh}>Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {boutiques.map((boutique) => (
                  <tr key={boutique.id}>
                    <td className={classesTd}>{boutique.numero}</td>
                    <td className={classesTd}>{boutique.nom_commerce ?? '—'}</td>
                    <td className={classesTd}>{boutique.marchand_id ?? '—'}</td>
                    <td className={classesTd}>{formaterMontant(boutique.loyer_mensuel)}</td>
                    <td className={classesTd}>
                      <Badge ton={boutique.statut === 'occupee' ? 'succes' : 'neutre'}>
                        {LIBELLES_STATUT_BOUTIQUE[boutique.statut]}
                      </Badge>
                    </td>
                    <td className={classesTd}>
                      <div className="flex flex-wrap gap-2">
                        <button
                          type="button"
                          onClick={() => editer(boutique)}
                          className={classesBoutonSecondaire}
                        >
                          Modifier
                        </button>
                        {boutique.statut === 'occupee' ? (
                          <button
                            type="button"
                            onClick={() => void liberer(boutique)}
                            className={classesBoutonSecondaire}
                          >
                            Libérer
                          </button>
                        ) : null}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : null}
      </Carte>
    </div>
  );
}
