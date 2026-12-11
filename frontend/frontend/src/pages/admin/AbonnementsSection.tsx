import { useState, type FormEvent } from 'react';
import { marcheApi } from '../../api/marcheApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import type { StatutAbonnement } from '../../types/marche';
import {
  LIBELLES_STATUT_ABONNEMENT,
  dateDuJour,
  formaterDate,
  formaterMontant,
} from '../../i18n/libelles';
import { Alerte, Badge, Carte, Champ, Chargement, EtatVide } from '../../components/ui';
import {
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesChamp,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

const DANS_UN_MOIS = new Date(Date.now() + 30 * 24 * 3600 * 1000)
  .toISOString()
  .slice(0, 10);

export function AbonnementsSection() {
  const marches = useRequete('marches-abonnements', () => marcheApi.listerMarches());
  const [marcheId, setMarcheId] = useState('');
  const [montant, setMontant] = useState('500.00');
  const [dateDebut, setDateDebut] = useState(dateDuJour());
  const [dateFin, setDateFin] = useState(DANS_UN_MOIS);
  const [message, setMessage] = useState<string | null>(null);

  const abonnements = useRequete(
    `abonnements-${marcheId}`,
    async () => (marcheId ? marcheApi.listerAbonnements(marcheId) : []),
  );

  const creer = useAction(async () => {
    if (!marcheId) {
      throw new Error('Sélectionnez un marché.');
    }

    return marcheApi.creerAbonnement(marcheId, {
      montant,
      date_debut: dateDebut,
      date_fin: dateFin,
    });
  });

  const changerStatut = useAction(
    async (id: string, statut: StatutAbonnement) =>
      marcheApi.modifierAbonnement(id, { statut }),
  );

  async function soumettre(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();
    setMessage(null);
    const resultat = await creer.executer();

    if (resultat) {
      setMessage('Abonnement créé.');
      abonnements.recharger();
    }
  }

  async function statut(id: string, valeur: StatutAbonnement) {
    const resultat = await changerStatut.executer(id, valeur);

    if (resultat) {
      setMessage(null);
      abonnements.recharger();
    }
  }

  return (
    <div className="space-y-5">
      <Carte
        titre="Abonnements du marché"
        description="Sélectionnez un marché pour consulter et gérer ses abonnements."
        actions={
          <select
            value={marcheId}
            onChange={(evenement) => setMarcheId(evenement.target.value)}
            className="rounded-lg border border-encre-300 bg-white px-3 py-2 text-sm"
          >
            <option value="">Choisir un marché…</option>
            {(marches.donnees ?? []).map((marche) => (
              <option key={marche.id} value={marche.id}>
                {marche.nom}
              </option>
            ))}
          </select>
        }
      >
        {marches.erreur ? <Alerte>{marches.erreur}</Alerte> : null}
        {!marcheId ? (
          <EtatVide>Sélectionnez un marché pour afficher ses abonnements.</EtatVide>
        ) : (
          <div className="space-y-5">
            <form
              onSubmit={(evenement) => void soumettre(evenement)}
              className="rounded-lg border border-encre-200 bg-encre-50/60 p-4"
            >
              {creer.erreur ? <Alerte>{creer.erreur}</Alerte> : null}
              {message ? <Alerte ton="succes">{message}</Alerte> : null}
              <div className="mt-1 grid gap-4 sm:grid-cols-3">
                <Champ libelle="Montant">
                  <input
                    type="number"
                    min={0}
                    step="0.01"
                    required
                    value={montant}
                    onChange={(evenement) => setMontant(evenement.target.value)}
                    className={classesChamp}
                  />
                </Champ>
                <Champ libelle="Date de début">
                  <input
                    type="date"
                    required
                    value={dateDebut}
                    onChange={(evenement) => setDateDebut(evenement.target.value)}
                    className={classesChamp}
                  />
                </Champ>
                <Champ libelle="Date de fin">
                  <input
                    type="date"
                    required
                    value={dateFin}
                    onChange={(evenement) => setDateFin(evenement.target.value)}
                    className={classesChamp}
                  />
                </Champ>
              </div>
              <button
                type="submit"
                disabled={creer.enCours}
                className={`mt-3 ${classesBoutonPrimaire}`}
              >
                {creer.enCours ? 'Création…' : 'Créer un abonnement'}
              </button>
            </form>

            <div>
              {abonnements.chargement ? <Chargement /> : null}
              {abonnements.erreur ? <Alerte>{abonnements.erreur}</Alerte> : null}
              {(abonnements.donnees ?? []).length === 0 && !abonnements.chargement ? (
                <EtatVide>Aucun abonnement pour ce marché.</EtatVide>
              ) : null}

              {(abonnements.donnees ?? []).length > 0 ? (
                <div className="overflow-x-auto">
                  <table className={classesTableau}>
                    <thead>
                      <tr>
                        <th className={classesTh}>Montant</th>
                        <th className={classesTh}>Début</th>
                        <th className={classesTh}>Fin</th>
                        <th className={classesTh}>Statut</th>
                        <th className={classesTh}>Actions</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-encre-100">
                      {(abonnements.donnees ?? []).map((abonnement) => (
                        <tr key={abonnement.id}>
                          <td className={classesTd}>
                            {formaterMontant(abonnement.montant)}
                          </td>
                          <td className={classesTd}>{formaterDate(abonnement.date_debut)}</td>
                          <td className={classesTd}>{formaterDate(abonnement.date_fin)}</td>
                          <td className={classesTd}>
                            <Badge
                              ton={
                                abonnement.statut === 'actif'
                                  ? 'succes'
                                  : abonnement.statut === 'expire'
                                    ? 'alerte'
                                    : 'neutre'
                              }
                            >
                              {LIBELLES_STATUT_ABONNEMENT[abonnement.statut]}
                            </Badge>
                          </td>
                          <td className={classesTd}>
                            <div className="flex flex-wrap gap-2">
                              {abonnement.statut !== 'actif' ? (
                                <button
                                  type="button"
                                  onClick={() => void statut(abonnement.id, 'actif')}
                                  className={classesBoutonSecondaire}
                                >
                                  Activer
                                </button>
                              ) : null}
                              {abonnement.statut !== 'expire' ? (
                                <button
                                  type="button"
                                  onClick={() => void statut(abonnement.id, 'expire')}
                                  className={classesBoutonSecondaire}
                                >
                                  Expirer
                                </button>
                              ) : null}
                              {abonnement.statut !== 'annule' ? (
                                <button
                                  type="button"
                                  onClick={() => void statut(abonnement.id, 'annule')}
                                  className={classesBoutonSecondaire}
                                >
                                  Annuler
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
            </div>
          </div>
        )}
      </Carte>

      {changerStatut.erreur ? <Alerte>{changerStatut.erreur}</Alerte> : null}
    </div>
  );
}
