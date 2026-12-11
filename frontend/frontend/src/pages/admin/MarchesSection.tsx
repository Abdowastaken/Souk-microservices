import { useState, type FormEvent } from 'react';
import { marcheApi } from '../../api/marcheApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import type { DonneesMarche, Marche, StatutMarche } from '../../types/marche';
import { LIBELLES_STATUT_MARCHE, formaterMontant } from '../../i18n/libelles';
import { Alerte, Badge, Carte, Champ, Chargement, EtatVide } from '../../components/ui';
import {
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesChamp,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

interface FormulaireMarche {
  nom: string;
  ville: string;
  adresse: string;
  tolerance: string;
  seuilAlerte: string;
  seuilSuspension: string;
  duree: string;
  statut: StatutMarche;
}

const FORMULAIRE_VIDE: FormulaireMarche = {
  nom: '',
  ville: '',
  adresse: '',
  tolerance: '2',
  seuilAlerte: '3',
  seuilSuspension: '5',
  duree: '6',
  statut: 'actif',
};

export function MarchesSection() {
  const { donnees, chargement, erreur, recharger } = useRequete(
    'marches-admin',
    () => marcheApi.listerMarches(),
  );
  const [formulaire, setFormulaire] = useState<FormulaireMarche>(FORMULAIRE_VIDE);
  const [edition, setEdition] = useState<Marche | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  const enregistrer = useAction(async (id: string | null, donnees: DonneesMarche) => {
    if (id) {
      return marcheApi.modifierMarche(id, donnees);
    }

    return marcheApi.creerMarche(donnees);
  });

  function modifier<Cle extends keyof FormulaireMarche>(
    champ: Cle,
    valeur: FormulaireMarche[Cle],
  ) {
    setFormulaire((precedent) => ({ ...precedent, [champ]: valeur }));
  }

  function chargerEdition(marche: Marche) {
    setEdition(marche);
    setFormulaire({
      nom: marche.nom,
      ville: marche.ville,
      adresse: marche.adresse ?? '',
      tolerance: marche.tolerance_poids_pct,
      seuilAlerte: String(marche.seuil_alerte_strikes),
      seuilSuspension: String(marche.seuil_suspension_strikes),
      duree: String(marche.duree_strike_mois),
      statut: marche.statut,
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

    const donnees: DonneesMarche = {
      nom: formulaire.nom,
      ville: formulaire.ville,
      adresse: formulaire.adresse || undefined,
      tolerance_poids_pct: formulaire.tolerance,
      seuil_alerte_strikes: Number(formulaire.seuilAlerte),
      seuil_suspension_strikes: Number(formulaire.seuilSuspension),
      duree_strike_mois: Number(formulaire.duree),
      statut: formulaire.statut,
    };

    const resultat = await enregistrer.executer(edition?.id ?? null, donnees);

    if (resultat) {
      setMessage(edition ? 'Marché mis à jour.' : 'Marché créé.');
      reinitialiser();
      recharger();
    }
  }

  const marches = donnees ?? [];

  return (
    <div className="space-y-5">
      <Carte
        titre={edition ? `Modifier « ${edition.nom} »` : 'Créer un marché'}
        description="Les seuils de strikes et la tolérance de poids sont modifiables par le responsable du marché."
      >
        <form onSubmit={(evenement) => void soumettre(evenement)} className="space-y-4">
          {enregistrer.erreur ? <Alerte>{enregistrer.erreur}</Alerte> : null}
          {message ? <Alerte ton="succes">{message}</Alerte> : null}

          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Champ libelle="Nom">
              <input
                required
                value={formulaire.nom}
                onChange={(evenement) => modifier('nom', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Ville">
              <input
                required
                value={formulaire.ville}
                onChange={(evenement) => modifier('ville', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Adresse">
              <input
                value={formulaire.adresse}
                onChange={(evenement) => modifier('adresse', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Tolérance de poids (%)">
              <input
                type="number"
                min={0}
                max={100}
                step="0.01"
                value={formulaire.tolerance}
                onChange={(evenement) => modifier('tolerance', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Seuil d'alerte (strikes)">
              <input
                type="number"
                min={1}
                value={formulaire.seuilAlerte}
                onChange={(evenement) => modifier('seuilAlerte', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Seuil de suspension (strikes)">
              <input
                type="number"
                min={1}
                value={formulaire.seuilSuspension}
                onChange={(evenement) =>
                  modifier('seuilSuspension', evenement.target.value)
                }
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Durée d'un strike (mois)">
              <input
                type="number"
                min={1}
                max={24}
                value={formulaire.duree}
                onChange={(evenement) => modifier('duree', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Statut">
              <select
                value={formulaire.statut}
                onChange={(evenement) =>
                  modifier('statut', evenement.target.value as StatutMarche)
                }
                className={classesChamp}
              >
                <option value="actif">Actif</option>
                <option value="inactif">Inactif</option>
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
                  ? 'Enregistrer les modifications'
                  : 'Créer le marché'}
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

      <Carte titre="Marchés" description="Vue globale des marchés de la plateforme.">
        {erreur ? <Alerte>{erreur}</Alerte> : null}
        {chargement ? <Chargement /> : null}

        {!chargement && marches.length === 0 ? (
          <EtatVide>Aucun marché enregistré.</EtatVide>
        ) : null}

        {marches.length > 0 ? (
          <div className="overflow-x-auto">
            <table className={classesTableau}>
              <thead>
                <tr>
                  <th className={classesTh}>Marché</th>
                  <th className={classesTh}>Ville</th>
                  <th className={classesTh}>Statut</th>
                  <th className={classesTh}>Tolérance</th>
                  <th className={classesTh}>Strikes</th>
                  <th className={classesTh}>Durée</th>
                  <th className={classesTh}>Responsable</th>
                  <th className={classesTh}>Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {marches.map((marche) => (
                  <tr key={marche.id}>
                    <td className={classesTd}>
                      <span className="font-medium text-encre-900">{marche.nom}</span>
                      <span className="ml-2 text-xs text-encre-400">#{marche.id}</span>
                    </td>
                    <td className={classesTd}>{marche.ville}</td>
                    <td className={classesTd}>
                      <Badge ton={marche.statut === 'actif' ? 'succes' : 'neutre'}>
                        {LIBELLES_STATUT_MARCHE[marche.statut]}
                      </Badge>
                    </td>
                    <td className={classesTd}>{formaterMontant(marche.tolerance_poids_pct)} %</td>
                    <td className={classesTd}>
                      {marche.seuil_alerte_strikes} / {marche.seuil_suspension_strikes}
                    </td>
                    <td className={classesTd}>{marche.duree_strike_mois} mois</td>
                    <td className={classesTd}>{marche.responsable_id ?? '—'}</td>
                    <td className={classesTd}>
                      <button
                        type="button"
                        onClick={() => chargerEdition(marche)}
                        className={classesBoutonSecondaire}
                      >
                        Modifier
                      </button>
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
