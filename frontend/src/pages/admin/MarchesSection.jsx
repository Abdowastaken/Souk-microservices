import { useState } from 'react';
import { marcheApi } from '../../api/marcheApi';
import { SelecteurPosition } from '../../components/carte/SelecteurPosition';
import { BORNES } from '../../config/carte';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import { LIBELLES_STATUT_MARCHE, formaterPourcentage } from '../../i18n/libelles';
import { Alerte, Badge, Carte, Champ, Chargement, EtatVide, Input } from '../../components/ui';
import { TEXTES_CARTE } from '../../i18n/textes';
import {
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesChamp,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

const FORMULAIRE_VIDE = {
  nom: '',
  ville: '',
  adresse: '',
  tolerance: '2',
  seuilAlerte: '3',
  seuilSuspension: '5',
  duree: '6',
  statut: 'actif',
  latitude: '',
  longitude: '',
};

const TC = TEXTES_CARTE.marche;

/** Coordonnée saisie : nombre dans les bornes, '' (vide) ou une erreur. */
function erreurCoordonnee(valeur, [min, max]) {
  if (valeur === '' || valeur === null || valeur === undefined) {
    return null;
  }

  const nombre = Number(valeur);

  return Number.isFinite(nombre) && nombre >= min && nombre <= max ? null : TC.bornes(min, max);
}

function erreursPosition(formulaire) {
  const erreurs = {
    latitude: erreurCoordonnee(formulaire.latitude, BORNES.latitude),
    longitude: erreurCoordonnee(formulaire.longitude, BORNES.longitude),
  };
  const vide = (v) => v === '' || v === null || v === undefined;

  if (!erreurs.latitude && !erreurs.longitude && vide(formulaire.latitude) !== vide(formulaire.longitude)) {
    erreurs[vide(formulaire.latitude) ? 'latitude' : 'longitude'] = TC.paire;
  }

  return erreurs;
}

export function MarchesSection() {
  const { donnees, chargement, erreur, recharger } = useRequete(
    'marches-admin',
    () => marcheApi.listerMarches(),
  );
  const [formulaire, setFormulaire] = useState(FORMULAIRE_VIDE);
  const [edition, setEdition] = useState(null);
  const [message, setMessage] = useState(null);

  const enregistrer = useAction(async (id, donnees) => {
    if (id) {
      return marcheApi.modifierMarche(id, donnees);
    }

    return marcheApi.creerMarche(donnees);
  });

  function modifier(champ, valeur) {
    setFormulaire((precedent) => ({ ...precedent, [champ]: valeur }));
  }

  function chargerEdition(marche) {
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
      latitude: marche.latitude == null ? '' : String(marche.latitude),
      longitude: marche.longitude == null ? '' : String(marche.longitude),
    });
    setMessage(null);
  }

  function reinitialiser() {
    setEdition(null);
    setFormulaire(FORMULAIRE_VIDE);
  }

  async function soumettre(evenement) {
    evenement.preventDefault();
    setMessage(null);

    if (Object.values(erreursPosition(formulaire)).some(Boolean)) {
      return;
    }

    const donnees = {
      nom: formulaire.nom,
      ville: formulaire.ville,
      adresse: formulaire.adresse || undefined,
      tolerance_poids_pct: formulaire.tolerance,
      seuil_alerte_strikes: Number(formulaire.seuilAlerte),
      seuil_suspension_strikes: Number(formulaire.seuilSuspension),
      duree_strike_mois: Number(formulaire.duree),
      statut: formulaire.statut,
      latitude: formulaire.latitude === '' ? null : Number(formulaire.latitude),
      longitude: formulaire.longitude === '' ? null : Number(formulaire.longitude),
    };

    const resultat = await enregistrer.executer(edition?.id ?? null, donnees);

    if (resultat) {
      setMessage(edition ? 'Marché mis à jour.' : 'Marché créé.');
      reinitialiser();
      recharger();
    }
  }

  const marches = donnees ?? [];
  const erreursCarte = erreursPosition(formulaire);
  const positionMarche =
    formulaire.latitude !== '' && formulaire.longitude !== '' && !erreursCarte.latitude && !erreursCarte.longitude
      ? { latitude: Number(formulaire.latitude), longitude: Number(formulaire.longitude) }
      : null;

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
                  modifier('statut', evenement.target.value)
                }
                className={classesChamp}
              >
                <option value="actif">Actif</option>
                <option value="inactif">Inactif</option>
              </select>
            </Champ>
          </div>

          <div className="grid gap-4 lg:grid-cols-[1fr_16rem]">
            <SelecteurPosition
              type="marche"
              valeur={positionMarche}
              onChange={(position) =>
                setFormulaire((precedent) => ({ ...precedent, latitude: String(position.latitude), longitude: String(position.longitude) }))
              }
              lieu={formulaire.ville || null}
              libelle={TC.libelle}
              aide={TC.aide}
              libelleCarte={TC.carte}
            />
            <div className="space-y-4">
              <Input
                libelle={TC.latitude}
                type="number"
                step="0.000001"
                min={BORNES.latitude[0]}
                max={BORNES.latitude[1]}
                aide={TC.bornes(...BORNES.latitude)}
                value={formulaire.latitude}
                onChange={(evenement) => modifier('latitude', evenement.target.value)}
                erreur={erreursCarte.latitude}
              />
              <Input
                libelle={TC.longitude}
                type="number"
                step="0.000001"
                min={BORNES.longitude[0]}
                max={BORNES.longitude[1]}
                aide={TC.bornes(...BORNES.longitude)}
                value={formulaire.longitude}
                onChange={(evenement) => modifier('longitude', evenement.target.value)}
                erreur={erreursCarte.longitude}
              />
            </div>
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
                    <td className={classesTd}>{formaterPourcentage(marche.tolerance_poids_pct)}</td>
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
