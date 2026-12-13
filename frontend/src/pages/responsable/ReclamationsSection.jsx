import { useState, type FormEvent } from 'react';
import { commandesApi } from '../../api/commandesApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import type {
  Reclamation,
  StatutReclamation,
} from '../../types/commandes';
import {
  LIBELLES_MOTIF,
  LIBELLES_STATUT_RECLAMATION,
  formaterDateHeure,
  formaterKg,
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

export function ReclamationsSection() {
  const [statut, setStatut] = useState<StatutReclamation | ''>('');
  const [selection, setSelection] = useState<Reclamation | null>(null);
  const [decision, setDecision] = useState<'validee' | 'rejetee'>('validee');
  const [motif, setMotif] = useState('');
  const [message, setMessage] = useState<string | null>(null);

  const { donnees, chargement, erreur, recharger } = useRequete(
    `reclamations-responsable-${statut}`,
    () => commandesApi.listerReclamations({ statut }),
  );

  const arbitrer = useAction(
    async (id: string, choix: 'validee' | 'rejetee', motifArbitrage: string) => {
      const resultat = await commandesApi.arbitrerReclamation(
        id,
        choix,
        motifArbitrage || undefined,
      );

      return resultat;
    },
  );

  function ouvrirArbitrage(reclamation: Reclamation) {
    setSelection(reclamation);
    setDecision('validee');
    setMotif('');
    setMessage(null);
    arbitrer.reinitialiser();
  }

  async function soumettre(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();

    if (!selection) {
      return;
    }

    const resultat = await arbitrer.executer(selection.id, decision, motif);

    if (resultat) {
      const details = resultat.strike
        ? ` Un strike a été enregistré (${resultat.etat_strikes.strikes_actifs} actif(s) sur ${resultat.etat_strikes.seuil_suspension_strikes} avant suspension).`
        : ` Aucun strike créé (${resultat.etat_strikes.strikes_actifs} actif(s)).`;

      setMessage(`Réclamation ${decision === 'validee' ? 'validée' : 'rejetée'}.${details}`);
      setSelection(null);
      recharger();
    }
  }

  const reclamations = donnees ?? [];

  return (
    <div className="space-y-5">
      <Carte
        titre="Litiges à arbitrer"
        description="Comparez le poids attendu et le poids reçu ; un écart supérieur à la tolérance ou un défaut de qualité confirmé génère un strike."
        actions={
          <select
            value={statut}
            onChange={(evenement) =>
              setStatut(evenement.target.value as StatutReclamation | '')
            }
            className="rounded-lg border border-encre-300 bg-white px-3 py-2 text-sm"
          >
            <option value="">Tous les statuts</option>
            <option value="ouverte">Ouvertes</option>
            <option value="contestee">Contestées</option>
            <option value="validee">Validées</option>
            <option value="rejetee">Rejetées</option>
          </select>
        }
      >
        {erreur ? <Alerte>{erreur}</Alerte> : null}
        {message ? <Alerte ton="succes">{message}</Alerte> : null}
        {chargement ? <Chargement /> : null}

        {!chargement && reclamations.length === 0 ? (
          <EtatVide>Aucune réclamation pour ce filtre.</EtatVide>
        ) : null}

        {reclamations.length > 0 ? (
          <div className="overflow-x-auto">
            <table className={classesTableau}>
              <thead>
                <tr>
                  <th className={classesTh}>Réclamation</th>
                  <th className={classesTh}>Commande</th>
                  <th className={classesTh}>Motif</th>
                  <th className={classesTh}>Attendu</th>
                  <th className={classesTh}>Reçu</th>
                  <th className={classesTh}>Écart</th>
                  <th className={classesTh}>Statut</th>
                  <th className={classesTh}>Réponse fournisseur</th>
                  <th className={classesTh}>Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {reclamations.map((reclamation) => {
                  const arbitrable =
                    reclamation.statut === 'ouverte' ||
                    reclamation.statut === 'contestee';

                  return (
                    <tr key={reclamation.id}>
                      <td className={classesTd}>
                        <div className="font-medium text-encre-900">
                          #{reclamation.id}
                        </div>
                        <div className="text-xs text-encre-500">
                          {formaterDateHeure(reclamation.created_at)}
                        </div>
                      </td>
                      <td className={classesTd}>#{reclamation.commande_id}</td>
                      <td className={classesTd}>
                        {LIBELLES_MOTIF[reclamation.motif]}
                      </td>
                      <td className={classesTd}>
                        {formaterKg(reclamation.poids_attendu_kg)} kg
                      </td>
                      <td className={classesTd}>
                        {formaterKg(reclamation.poids_recu_kg)} kg
                      </td>
                      <td className={classesTd}>
                        <span
                          className={
                            Number(reclamation.ecart_pct) > 0
                              ? 'font-medium text-red-600'
                              : 'text-encre-600'
                          }
                        >
                          {formaterKg(reclamation.ecart_pct, 2)} %
                        </span>
                      </td>
                      <td className={classesTd}>
                        <Badge
                          ton={
                            reclamation.statut === 'validee'
                              ? 'succes'
                              : reclamation.statut === 'rejetee'
                                ? 'neutre'
                                : reclamation.statut === 'contestee'
                                  ? 'alerte'
                                  : 'info'
                          }
                        >
                          {LIBELLES_STATUT_RECLAMATION[reclamation.statut]}
                        </Badge>
                      </td>
                      <td className={classesTd}>
                        <span className="block max-w-56 whitespace-normal text-xs text-encre-600">
                          {reclamation.reponse_fournisseur ?? '—'}
                        </span>
                      </td>
                      <td className={classesTd}>
                        {arbitrable ? (
                          <button
                            type="button"
                            onClick={() => ouvrirArbitrage(reclamation)}
                            className={classesBoutonSecondaire}
                          >
                            Arbitrer
                          </button>
                        ) : (
                          <span className="text-xs text-encre-400">Traitée</span>
                        )}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        ) : null}
      </Carte>

      {selection ? (
        <Carte
          titre={`Arbitrage de la réclamation #${selection.id}`}
          description={selection.description ?? undefined}
        >
          <form onSubmit={(evenement) => void soumettre(evenement)} className="space-y-4">
            {arbitrer.erreur ? <Alerte>{arbitrer.erreur}</Alerte> : null}

            <div className="grid gap-3 sm:grid-cols-3">
              <div className="rounded-lg border border-encre-200 bg-encre-50 p-3 text-sm">
                <p className="text-xs uppercase tracking-wide text-encre-500">
                  Poids attendu
                </p>
                <p className="mt-1 font-semibold text-encre-900">
                  {formaterKg(selection.poids_attendu_kg)} kg
                </p>
              </div>
              <div className="rounded-lg border border-encre-200 bg-encre-50 p-3 text-sm">
                <p className="text-xs uppercase tracking-wide text-encre-500">
                  Poids reçu
                </p>
                <p className="mt-1 font-semibold text-encre-900">
                  {formaterKg(selection.poids_recu_kg)} kg
                </p>
              </div>
              <div className="rounded-lg border border-encre-200 bg-encre-50 p-3 text-sm">
                <p className="text-xs uppercase tracking-wide text-encre-500">
                  Écart constaté
                </p>
                <p className="mt-1 font-semibold text-encre-900">
                  {formaterKg(selection.ecart_pct, 2)} %
                </p>
              </div>
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
              <Champ libelle="Décision">
                <select
                  value={decision}
                  onChange={(evenement) =>
                    setDecision(evenement.target.value as 'validee' | 'rejetee')
                  }
                  className={classesChamp}
                >
                  <option value="validee">Valider la réclamation</option>
                  <option value="rejetee">Rejeter la réclamation</option>
                </select>
              </Champ>
              <Champ libelle="Motif de l’arbitrage (facultatif)">
                <input
                  value={motif}
                  onChange={(evenement) => setMotif(evenement.target.value)}
                  className={classesChamp}
                  placeholder="Écart confirmé après contrôle…"
                />
              </Champ>
            </div>

            <div className="flex flex-wrap gap-2">
              <button
                type="submit"
                disabled={arbitrer.enCours}
                className={
                  decision === 'validee'
                    ? classesBoutonPrimaire
                    : classesBoutonDanger
                }
              >
                {arbitrer.enCours
                  ? 'Arbitrage…'
                  : decision === 'validee'
                    ? 'Valider la réclamation'
                    : 'Rejeter la réclamation'}
              </button>
              <button
                type="button"
                onClick={() => setSelection(null)}
                className={classesBoutonSecondaire}
              >
                Annuler
              </button>
            </div>
          </form>
        </Carte>
      ) : null}
    </div>
  );
}
