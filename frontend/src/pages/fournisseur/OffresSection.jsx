import { useEffect, useState, type FormEvent } from 'react';
import { catalogueApi } from '../../api/catalogueApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import { useAuth } from '../../context/AuthContext';
import type { Offre, Qualite } from '../../types/catalogue';
import {
  LIBELLES_QUALITE,
  LIBELLES_STATUT_OFFRE,
  LIBELLES_VALIDATION,
  dateDuJour,
  formaterKg,
  formaterMontant,
} from '../../i18n/libelles';
import { Alerte, Badge, Carte, Champ, Chargement, EtatVide } from '../../components/ui';
import {
  classesBoutonDanger,
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesChamp,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

interface FormulaireOffre {
  produitId: string;
  disponible: string;
  minimum: string;
  prix: string;
  qualite: Qualite;
  dateDisponibilite: string;
}

const FORMULAIRE_VIDE: FormulaireOffre = {
  produitId: '',
  disponible: '',
  minimum: '1.000',
  prix: '',
  qualite: 'premiere',
  dateDisponibilite: '',
};

export function OffresSection() {
  const { utilisateur } = useAuth();
  const produits = useRequete('produits-fournisseur', () =>
    catalogueApi.listerProduits(),
  );
  const { donnees, chargement, erreur, recharger } = useRequete(
    'offres-fournisseur',
    () => catalogueApi.mesOffres(),
  );

  const [formulaire, setFormulaire] = useState<FormulaireOffre>(FORMULAIRE_VIDE);
  const [edition, setEdition] = useState<Offre | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  const profil = donnees?.fournisseur ?? utilisateur?.fournisseur ?? null;
  const valide = profil?.statut_validation === 'valide';

  const enregistrer = useAction(
    (id: string | null, donneesOffre: Parameters<typeof catalogueApi.creerOffre>[0]) =>
      id
        ? catalogueApi.modifierOffre(id, donneesOffre)
        : catalogueApi.creerOffre(donneesOffre),
  );

  const statut = useAction((id: string, action: 'masquer' | 'publier' | 'retirer') =>
    action === 'masquer'
      ? catalogueApi.masquerOffre(id)
      : action === 'publier'
        ? catalogueApi.publierOffre(id)
        : catalogueApi.retirerOffre(id),
  );

  useEffect(() => {
    if (edition) {
      setFormulaire({
        produitId: edition.produit_id,
        disponible: edition.quantite_disponible_kg,
        minimum: edition.quantite_min_kg,
        prix: edition.prix_kg,
        qualite: edition.qualite,
        dateDisponibilite: edition.date_disponibilite ?? '',
      });
    }
  }, [edition]);

  function modifier<Cle extends keyof FormulaireOffre>(
    champ: Cle,
    valeur: FormulaireOffre[Cle],
  ) {
    setFormulaire((precedent) => ({ ...precedent, [champ]: valeur }));
  }

  function editer(offre: Offre) {
    setEdition(offre);
    setMessage(null);
    enregistrer.reinitialiser();
  }

  function reinitialiser() {
    setEdition(null);
    setFormulaire(FORMULAIRE_VIDE);
  }

  async function soumettre(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();
    setMessage(null);

    const resultat = await enregistrer.executer(edition?.id ?? null, {
      produit_id: formulaire.produitId,
      quantite_disponible_kg: formulaire.disponible,
      quantite_min_kg: formulaire.minimum,
      prix_kg: formulaire.prix,
      qualite: formulaire.qualite,
      date_disponibilite: formulaire.dateDisponibilite || null,
    });

    if (resultat) {
      setMessage(edition ? 'Offre mise à jour.' : 'Offre publiée.');
      reinitialiser();
      recharger();
    }
  }

  async function changerStatut(
    offre: Offre,
    action: 'masquer' | 'publier' | 'retirer',
  ) {
    setMessage(null);
    const resultat = await statut.executer(offre.id, action);

    if (resultat) {
      setMessage(
        action === 'masquer'
          ? 'Offre masquée.'
          : action === 'publier'
            ? 'Offre publiée.'
            : 'Offre retirée.',
      );
      recharger();
    }
  }

  const offres = donnees?.offres ?? [];

  return (
    <div className="space-y-5">
      {!valide && profil ? (
        <Alerte ton={profil.statut_validation === 'refuse' ? 'danger' : 'alerte'}>
          Dossier fournisseur {LIBELLES_VALIDATION[profil.statut_validation].toLowerCase()}.
          {profil.statut_validation === 'en_attente'
            ? ' Vous pourrez publier des offres dès la validation par un administrateur.'
            : profil.motif_refus
              ? ` Motif : ${profil.motif_refus}`
              : ''}
        </Alerte>
      ) : null}

      <Carte
        titre={edition ? `Modifier l’offre #${edition.id}` : 'Publier une offre'}
        description="Prix au kilo, quantité disponible, quantité minimum de commande et qualité."
      >
        <form onSubmit={(evenement) => void soumettre(evenement)} className="space-y-4">
          {enregistrer.erreur ? <Alerte>{enregistrer.erreur}</Alerte> : null}
          {message ? <Alerte ton="succes">{message}</Alerte> : null}

          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Champ libelle="Produit">
              <select
                required
                disabled={edition !== null}
                value={formulaire.produitId}
                onChange={(evenement) => modifier('produitId', evenement.target.value)}
                className={classesChamp}
              >
                <option value="">Choisir un produit…</option>
                {(produits.donnees ?? []).map((produit) => (
                  <option key={produit.id} value={produit.id}>
                    {produit.nom}
                  </option>
                ))}
              </select>
            </Champ>
            <Champ libelle="Quantité disponible (kg)">
              <input
                type="number"
                min={0}
                step="0.001"
                required
                value={formulaire.disponible}
                onChange={(evenement) => modifier('disponible', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Quantité minimum (kg)">
              <input
                type="number"
                min={0}
                step="0.001"
                required
                value={formulaire.minimum}
                onChange={(evenement) => modifier('minimum', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Prix au kg">
              <input
                type="number"
                min={0.01}
                step="0.01"
                required
                value={formulaire.prix}
                onChange={(evenement) => modifier('prix', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Qualité">
              <select
                value={formulaire.qualite}
                onChange={(evenement) =>
                  modifier('qualite', evenement.target.value as Qualite)
                }
                className={classesChamp}
              >
                <option value="extra">Extra</option>
                <option value="premiere">Première</option>
                <option value="deuxieme">Deuxième</option>
              </select>
            </Champ>
            <Champ libelle="Disponible à partir du (facultatif)">
              <input
                type="date"
                min={dateDuJour()}
                value={formulaire.dateDisponibilite}
                onChange={(evenement) =>
                  modifier('dateDisponibilite', evenement.target.value)
                }
                className={classesChamp}
              />
            </Champ>
          </div>

          <div className="flex flex-wrap gap-2">
            <button
              type="submit"
              disabled={enregistrer.enCours || !valide}
              className={classesBoutonPrimaire}
            >
              {enregistrer.enCours
                ? 'Enregistrement…'
                : edition
                  ? 'Enregistrer les modifications'
                  : 'Publier l’offre'}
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

      <Carte titre="Mes offres" description="Une offre masquée n’apparaît plus dans le catalogue marchand.">
        {erreur ? <Alerte>{erreur}</Alerte> : null}
        {statut.erreur ? <Alerte>{statut.erreur}</Alerte> : null}
        {chargement ? <Chargement /> : null}

        {!chargement && offres.length === 0 ? (
          <EtatVide>Aucune offre publiée pour l’instant.</EtatVide>
        ) : null}

        {offres.length > 0 ? (
          <div className="overflow-x-auto">
            <table className={classesTableau}>
              <thead>
                <tr>
                  <th className={classesTh}>Produit</th>
                  <th className={classesTh}>Qualité</th>
                  <th className={classesTh}>Disponible</th>
                  <th className={classesTh}>Minimum</th>
                  <th className={classesTh}>Prix / kg</th>
                  <th className={classesTh}>Statut</th>
                  <th className={classesTh}>Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {offres.map((offre) => (
                  <tr key={offre.id}>
                    <td className={classesTd}>
                      <span className="font-medium text-encre-900">
                        {offre.produit?.nom ?? `Produit #${offre.produit_id}`}
                      </span>
                    </td>
                    <td className={classesTd}>{LIBELLES_QUALITE[offre.qualite]}</td>
                    <td className={classesTd}>
                      {formaterKg(offre.quantite_disponible_kg)} kg
                    </td>
                    <td className={classesTd}>
                      {formaterKg(offre.quantite_min_kg)} kg
                    </td>
                    <td className={classesTd}>{formaterMontant(offre.prix_kg)}</td>
                    <td className={classesTd}>
                      <Badge
                        ton={
                          offre.statut === 'active'
                            ? 'succes'
                            : offre.statut === 'epuisee'
                              ? 'alerte'
                              : 'neutre'
                        }
                      >
                        {LIBELLES_STATUT_OFFRE[offre.statut]}
                      </Badge>
                    </td>
                    <td className={classesTd}>
                      <div className="flex flex-wrap gap-2">
                        {offre.statut !== 'retiree' ? (
                          <button
                            type="button"
                            onClick={() => editer(offre)}
                            className={classesBoutonSecondaire}
                          >
                            Modifier
                          </button>
                        ) : null}
                        {offre.statut === 'active' ? (
                          <button
                            type="button"
                            onClick={() => void changerStatut(offre, 'masquer')}
                            className={classesBoutonSecondaire}
                          >
                            Masquer
                          </button>
                        ) : null}
                        {offre.statut === 'masquee' || offre.statut === 'epuisee' ? (
                          <button
                            type="button"
                            onClick={() => void changerStatut(offre, 'publier')}
                            className={classesBoutonSecondaire}
                          >
                            Publier
                          </button>
                        ) : null}
                        {offre.statut !== 'retiree' ? (
                          <button
                            type="button"
                            onClick={() => void changerStatut(offre, 'retirer')}
                            className={classesBoutonDanger}
                          >
                            Retirer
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
