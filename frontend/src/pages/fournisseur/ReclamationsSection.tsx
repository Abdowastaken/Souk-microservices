import { useState, type FormEvent } from 'react';
import { commandesApi } from '../../api/commandesApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import type { Reclamation, StatutReclamation } from '../../types/commandes';
import {
  LIBELLES_MOTIF,
  LIBELLES_STATUT_RECLAMATION,
  formaterDateHeure,
  formaterKg,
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

export function ReclamationsSection() {
  const [statut, setStatut] = useState<StatutReclamation | ''>('');
  const [selection, setSelection] = useState<Reclamation | null>(null);
  const [decision, setDecision] = useState<'accepte' | 'conteste'>('accepte');
  const [reponse, setReponse] = useState('');
  const [message, setMessage] = useState<string | null>(null);

  const { donnees, chargement, erreur, recharger } = useRequete(
    `reclamations-fournisseur-${statut}`,
    () => commandesApi.listerReclamations({ statut }),
  );

  const repondre = useAction(
    (id: string, choix: 'accepte' | 'conteste', texte: string) =>
      commandesApi.repondreReclamation(id, choix, texte),
  );

  function ouvrir(reclamation: Reclamation) {
    setSelection(reclamation);
    setDecision('accepte');
    setReponse('');
    setMessage(null);
    repondre.reinitialiser();
  }

  async function soumettre(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();

    if (!selection) {
      return;
    }

    const resultat = await repondre.executer(selection.id, decision, reponse);

    if (resultat) {
      setMessage(
        decision === 'accepte'
          ? `Réclamation #${resultat.id} acceptée.`
          : `Réclamation #${resultat.id} contestée.`,
      );
      setSelection(null);
      recharger();
    }
  }

  const reclamations = donnees ?? [];

  return (
    <div className="space-y-5">
      <Carte
        titre="Réclamations"
        description="Acceptez ou contestez les écarts constatés à la réception. Votre réponse est transmise au responsable du marché."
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
                  <th className={classesTh}>Ma réponse</th>
                  <th className={classesTh}>Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {reclamations.map((reclamation) => {
                  const repondable =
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
                        {formaterKg(reclamation.ecart_pct, 2)} %
                      </td>
                      <td className={classesTd}>
                        <Badge
                          ton={
                            reclamation.statut === 'validee'
                              ? 'danger'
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
                        {repondable ? (
                          <button
                            type="button"
                            onClick={() => ouvrir(reclamation)}
                            className={classesBoutonSecondaire}
                          >
                            Répondre
                          </button>
                        ) : (
                          <span className="text-xs text-encre-400">Arbitrée</span>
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
          titre={`Répondre à la réclamation #${selection.id}`}
          description={selection.description ?? undefined}
        >
          <form onSubmit={(evenement) => void soumettre(evenement)} className="max-w-2xl space-y-4">
            {repondre.erreur ? <Alerte>{repondre.erreur}</Alerte> : null}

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
                  Écart
                </p>
                <p className="mt-1 font-semibold text-encre-900">
                  {formaterKg(selection.ecart_pct, 2)} %
                </p>
              </div>
            </div>

            <Champ libelle="Décision">
              <select
                value={decision}
                onChange={(evenement) =>
                  setDecision(evenement.target.value as 'accepte' | 'conteste')
                }
                className={classesChamp}
              >
                <option value="accepte">Accepter la réclamation</option>
                <option value="conteste">Contester la réclamation</option>
              </select>
            </Champ>

            <Champ libelle="Ma réponse">
              <textarea
                required
                rows={4}
                maxLength={2000}
                value={reponse}
                onChange={(evenement) => setReponse(evenement.target.value)}
                className={classesChamp}
                placeholder="Précisez les raisons de votre décision…"
              />
            </Champ>

            <div className="flex gap-2">
              <button
                type="submit"
                disabled={repondre.enCours || reponse.trim() === ''}
                className={classesBoutonPrimaire}
              >
                {repondre.enCours ? 'Envoi…' : 'Envoyer ma réponse'}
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
