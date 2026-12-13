import { useState, type FormEvent } from 'react';
import { commandesApi } from '../../api/commandesApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import type {
  Commande,
  MotifReclamation,
  StatutCommande,
  StatutReclamation,
} from '../../types/commandes';
import {
  LIBELLES_MODE_LIVRAISON,
  LIBELLES_MODE_PAIEMENT,
  LIBELLES_MOTIF,
  LIBELLES_STATUT_COMMANDE,
  LIBELLES_STATUT_PAIEMENT,
  LIBELLES_STATUT_RECLAMATION,
  dateDuJour,
  formaterDate,
  formaterDateHeure,
  formaterKg,
  formaterMontant,
} from '../../i18n/libelles';
import {
  Alerte,
  Badge,
  Carte,
  Champ,
  Chargement,
  EtatVide,
  type Ton,
} from '../../components/ui';
import {
  classesBoutonDanger,
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesChamp,
  classesChampCompact,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

const STATUTS_PAYABLES: StatutCommande[] = [
  'acceptee',
  'en_preparation',
  'en_livraison',
  'prete_a_recuperer',
  'livree',
  'receptionnee',
  'litige',
];

// Le marchand n'annule librement qu'avant acceptation : ensuite, seul le
// fournisseur peut annuler (le service commandes répond 409 sinon).
const STATUTS_ANNULABLES: StatutCommande[] = ['en_attente'];

const STATUTS_ANNULABLES_PAR_FOURNISSEUR: StatutCommande[] = [
  'acceptee',
  'en_preparation',
];

const TON_STATUT: Record<StatutCommande, Ton> = {
  en_attente: 'alerte',
  acceptee: 'info',
  refusee: 'neutre',
  en_preparation: 'info',
  en_livraison: 'info',
  prete_a_recuperer: 'info',
  livree: 'succes',
  receptionnee: 'succes',
  litige: 'danger',
  annulee: 'neutre',
};

const TON_PAIEMENT: Record<string, Ton> = {
  non_paye: 'danger',
  partiel: 'alerte',
  paye: 'succes',
};

const TON_RECLAMATION: Record<StatutReclamation, Ton> = {
  ouverte: 'info',
  contestee: 'alerte',
  validee: 'danger',
  rejetee: 'neutre',
};

interface LigneReceptionSaisie {
  quantite: string;
  motif: MotifReclamation | '';
  description: string;
}

export function CommandesSection() {
  const [statut, setStatut] = useState<StatutCommande | ''>('');
  const [detailId, setDetailId] = useState<string | null>(null);
  const [receptions, setReceptions] = useState<Record<string, LigneReceptionSaisie>>(
    {},
  );
  const [paiementMontant, setPaiementMontant] = useState('');
  const [paiementMode, setPaiementMode] = useState('especes');
  const [paiementDate, setPaiementDate] = useState(dateDuJour());
  const [message, setMessage] = useState<string | null>(null);

  const { donnees, chargement, erreur, recharger } = useRequete(
    `commandes-marchand-${statut}`,
    () => commandesApi.listerCommandes({ statut }),
  );

  const reception = useAction(
    (id: string, lignes: Parameters<typeof commandesApi.receptionnerCommande>[1]) =>
      commandesApi.receptionnerCommande(id, lignes),
  );
  const paiement = useAction(
    (id: string, montant: string, mode: string, date: string) =>
      commandesApi.enregistrerPaiement(id, {
        montant,
        mode: mode as 'especes' | 'virement' | 'cheque' | 'autre',
        date_paiement: date || undefined,
      }),
  );
  const annulation = useAction((id: string) => commandesApi.annulerCommande(id));

  const commandes = donnees ?? [];
  const detail = commandes.find((commande) => commande.id === detailId) ?? null;

  function ouvrirDetail(commande: Commande) {
    setDetailId(commande.id);
    setMessage(null);
    reception.reinitialiser();
    paiement.reinitialiser();
    annulation.reinitialiser();

    const saisies: Record<string, LigneReceptionSaisie> = {};

    for (const ligne of commande.lignes ?? []) {
      saisies[ligne.id] = {
        quantite: ligne.quantite_kg,
        motif: '',
        description: '',
      };
    }

    setReceptions(saisies);
    setPaiementMontant(
      Math.max(
        0,
        Number(commande.montant_total) - Number(commande.montant_paye),
      ).toFixed(2),
    );
    setPaiementMode('especes');
    setPaiementDate(dateDuJour());
  }

  async function soumettreReception(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();

    if (!detail) {
      return;
    }

    setMessage(null);

    const resultat = await reception.executer(
      detail.id,
      (detail.lignes ?? []).map((ligne) => ({
        ligne_id: ligne.id,
        quantite_recue_kg: receptions[ligne.id]?.quantite ?? ligne.quantite_kg,
        motif: receptions[ligne.id]?.motif || undefined,
        description: receptions[ligne.id]?.description || undefined,
      })),
    );

    if (resultat) {
      setMessage(
        resultat.statut === 'litige'
          ? `Commande #${resultat.id} réceptionnée avec réclamation : elle passe en litige.`
          : `Commande #${resultat.id} réceptionnée.`,
      );
      recharger();
      setDetailId(null);
    }
  }

  async function soumettrePaiement(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();

    if (!detail) {
      return;
    }

    setMessage(null);
    const resultat = await paiement.executer(
      detail.id,
      paiementMontant,
      paiementMode,
      paiementDate,
    );

    if (resultat) {
      setMessage(`Paiement enregistré sur la commande #${detail.id}.`);
      recharger();
      setDetailId(null);
    }
  }

  async function annuler(commande: Commande) {
    setMessage(null);
    const resultat = await annulation.executer(commande.id);

    if (resultat) {
      setMessage(`Commande #${resultat.id} annulée.`);
      recharger();
      setDetailId(null);
    }
  }

  const restantDu = detail
    ? Math.max(0, Number(detail.montant_total) - Number(detail.montant_paye))
    : 0;

  return (
    <div className="space-y-5">
      <Carte
        titre="Mes commandes"
        description="Suivi, réception, paiements et annulations."
        actions={
          <select
            value={statut}
            onChange={(evenement) =>
              setStatut(evenement.target.value as StatutCommande | '')
            }
            className="rounded-lg border border-encre-300 bg-white px-3 py-2 text-sm"
          >
            <option value="">Tous les statuts</option>
            {(
              Object.keys(LIBELLES_STATUT_COMMANDE) as StatutCommande[]
            ).map((valeur) => (
              <option key={valeur} value={valeur}>
                {LIBELLES_STATUT_COMMANDE[valeur]}
              </option>
            ))}
          </select>
        }
      >
        {erreur ? <Alerte>{erreur}</Alerte> : null}
        {message ? <Alerte ton="succes">{message}</Alerte> : null}
        {annulation.erreur ? <Alerte>{annulation.erreur}</Alerte> : null}
        {chargement ? <Chargement /> : null}

        {!chargement && commandes.length === 0 ? (
          <EtatVide>Aucune commande pour ce filtre.</EtatVide>
        ) : null}

        {commandes.length > 0 ? (
          <div className="overflow-x-auto">
            <table className={classesTableau}>
              <thead>
                <tr>
                  <th className={classesTh}>Commande</th>
                  <th className={classesTh}>Fournisseur</th>
                  <th className={classesTh}>Mode</th>
                  <th className={classesTh}>Total</th>
                  <th className={classesTh}>Statut</th>
                  <th className={classesTh}>Paiement</th>
                  <th className={classesTh}>Créée le</th>
                  <th className={classesTh}>Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {commandes.map((commande) => (
                  <tr key={commande.id}>
                    <td className={classesTd}>
                      <span className="font-medium text-encre-900">
                        #{commande.id}
                      </span>
                    </td>
                    <td className={classesTd}>#{commande.fournisseur_id}</td>
                    <td className={classesTd}>
                      {LIBELLES_MODE_LIVRAISON[commande.mode_livraison]}
                    </td>
                    <td className={classesTd}>
                      {formaterMontant(commande.montant_total)}
                    </td>
                    <td className={classesTd}>
                      <Badge ton={TON_STATUT[commande.statut]}>
                        {LIBELLES_STATUT_COMMANDE[commande.statut]}
                      </Badge>
                    </td>
                    <td className={classesTd}>
                      <Badge ton={TON_PAIEMENT[commande.statut_paiement] ?? 'neutre'}>
                        {LIBELLES_STATUT_PAIEMENT[commande.statut_paiement]}
                      </Badge>
                    </td>
                    <td className={classesTd}>
                      {formaterDateHeure(commande.created_at)}
                    </td>
                    <td className={classesTd}>
                      <div className="flex flex-wrap gap-2">
                        <button
                          type="button"
                          onClick={() => ouvrirDetail(commande)}
                          className={classesBoutonSecondaire}
                        >
                          Détails
                        </button>
                        {STATUTS_ANNULABLES.includes(commande.statut) ? (
                          <button
                            type="button"
                            onClick={() => void annuler(commande)}
                            disabled={annulation.enCours}
                            className={classesBoutonDanger}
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
      </Carte>

      {detail ? (
        <Carte
          titre={`Commande #${detail.id}`}
          description={`${LIBELLES_STATUT_COMMANDE[detail.statut]} — ${formaterMontant(detail.montant_paye)} payés sur ${formaterMontant(detail.montant_total)}.`}
          actions={
            <button
              type="button"
              onClick={() => setDetailId(null)}
              className={classesBoutonSecondaire}
            >
              Fermer
            </button>
          }
        >
          <div className="space-y-5">
            <div className="grid gap-3 text-sm sm:grid-cols-3">
              <div className="rounded-lg border border-encre-200 bg-encre-50 p-3">
                <p className="text-xs uppercase tracking-wide text-encre-500">
                  Livraison
                </p>
                <p className="mt-1 font-medium text-encre-900">
                  {LIBELLES_MODE_LIVRAISON[detail.mode_livraison]}
                </p>
                <p className="text-xs text-encre-500">
                  {detail.livraison?.adresse ?? 'Aucune adresse'}
                </p>
                <p className="text-xs text-encre-500">
                  Date prévue : {formaterDate(detail.livraison?.date_prevue)}
                </p>
              </div>
              <div className="rounded-lg border border-encre-200 bg-encre-50 p-3">
                <p className="text-xs uppercase tracking-wide text-encre-500">
                  Paiement
                </p>
                <p className="mt-1 font-medium text-encre-900">
                  {LIBELLES_STATUT_PAIEMENT[detail.statut_paiement]}
                </p>
                <p className="text-xs text-encre-500">
                  Reste dû : {formaterMontant(restantDu)}
                </p>
              </div>
              <div className="rounded-lg border border-encre-200 bg-encre-50 p-3">
                <p className="text-xs uppercase tracking-wide text-encre-500">
                  Date souhaitée
                </p>
                <p className="mt-1 font-medium text-encre-900">
                  {formaterDate(detail.date_souhaitee)}
                </p>
              </div>
            </div>

            <div className="overflow-x-auto">
              <table className={classesTableau}>
                <thead>
                  <tr>
                    <th className={classesTh}>Produit</th>
                    <th className={classesTh}>Quantité</th>
                    <th className={classesTh}>Reçu</th>
                    <th className={classesTh}>Prix / kg</th>
                    <th className={classesTh}>Montant</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-encre-100">
                  {(detail.lignes ?? []).map((ligne) => (
                    <tr key={ligne.id}>
                      <td className={classesTd}>{ligne.produit_nom}</td>
                      <td className={classesTd}>
                        {formaterKg(ligne.quantite_kg)} kg
                      </td>
                      <td className={classesTd}>
                        {ligne.quantite_recue_kg
                          ? `${formaterKg(ligne.quantite_recue_kg)} kg`
                          : '—'}
                      </td>
                      <td className={classesTd}>{formaterMontant(ligne.prix_kg)}</td>
                      <td className={classesTd}>
                        {formaterMontant(ligne.montant_ligne)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            {(detail.reclamations ?? []).length > 0 ? (
              <div>
                <h3 className="mb-2 text-sm font-semibold text-encre-900">
                  Réclamations
                </h3>
                <div className="space-y-2">
                  {(detail.reclamations ?? []).map((reclamation) => (
                    <div
                      key={reclamation.id}
                      className="rounded-lg border border-encre-200 p-3 text-sm"
                    >
                      <div className="flex flex-wrap items-center gap-2">
                        <Badge ton={TON_RECLAMATION[reclamation.statut]}>
                          {LIBELLES_STATUT_RECLAMATION[reclamation.statut]}
                        </Badge>
                        <span className="font-medium text-encre-800">
                          {LIBELLES_MOTIF[reclamation.motif]}
                        </span>
                        <span className="text-xs text-encre-500">
                          Attendu {formaterKg(reclamation.poids_attendu_kg)} kg ·
                          reçu {formaterKg(reclamation.poids_recu_kg)} kg · écart{' '}
                          {formaterKg(reclamation.ecart_pct, 2)} %
                        </span>
                      </div>
                      {reclamation.description ? (
                        <p className="mt-1 text-xs text-encre-600">
                          {reclamation.description}
                        </p>
                      ) : null}
                    </div>
                  ))}
                </div>
              </div>
            ) : null}

            {(detail.paiements ?? []).length > 0 ? (
              <div>
                <h3 className="mb-2 text-sm font-semibold text-encre-900">
                  Paiements
                </h3>
                <ul className="space-y-1 text-sm text-encre-700">
                  {(detail.paiements ?? []).map((p) => (
                    <li key={p.id}>
                      {formaterMontant(p.montant)} —{' '}
                      {LIBELLES_MODE_PAIEMENT[p.mode]} le {formaterDate(p.date_paiement)}
                    </li>
                  ))}
                </ul>
              </div>
            ) : null}

            {detail.statut === 'livree' ? (
              <form
                onSubmit={(evenement) => void soumettreReception(evenement)}
                className="space-y-3 rounded-lg border border-encre-200 bg-encre-50/60 p-4"
              >
                <h3 className="text-sm font-semibold text-encre-900">
                  Réception de la commande
                </h3>
                {reception.erreur ? <Alerte>{reception.erreur}</Alerte> : null}
                <div className="overflow-x-auto">
                  <table className={classesTableau}>
                    <thead>
                      <tr>
                        <th className={classesTh}>Produit</th>
                        <th className={classesTh}>Quantité reçue (kg)</th>
                        <th className={classesTh}>Motif</th>
                        <th className={classesTh}>Description</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-encre-100">
                      {(detail.lignes ?? []).map((ligne) => (
                        <tr key={ligne.id}>
                          <td className={classesTd}>{ligne.produit_nom}</td>
                          <td className={classesTd}>
                            <input
                              type="number"
                              min={0}
                              step="0.001"
                              required
                              value={receptions[ligne.id]?.quantite ?? ''}
                              onChange={(evenement) =>
                                setReceptions((precedent) => ({
                                  ...precedent,
                                  [ligne.id]: {
                                    ...precedent[ligne.id],
                                    quantite: evenement.target.value,
                                  },
                                }))
                              }
                              className={`w-28 ${classesChampCompact}`}
                            />
                          </td>
                          <td className={classesTd}>
                            <select
                              value={receptions[ligne.id]?.motif ?? ''}
                              onChange={(evenement) =>
                                setReceptions((precedent) => ({
                                  ...precedent,
                                  [ligne.id]: {
                                    ...precedent[ligne.id],
                                    motif: evenement.target.value as
                                      | MotifReclamation
                                      | '',
                                  },
                                }))
                              }
                              className={classesChampCompact}
                            >
                              <option value="">Conforme</option>
                              <option value="poids_manquant">Poids manquant</option>
                              <option value="qualite">Qualité</option>
                              <option value="autre">Autre</option>
                            </select>
                          </td>
                          <td className={classesTd}>
                            <input
                              value={receptions[ligne.id]?.description ?? ''}
                              onChange={(evenement) =>
                                setReceptions((precedent) => ({
                                  ...precedent,
                                  [ligne.id]: {
                                    ...precedent[ligne.id],
                                    description: evenement.target.value,
                                  },
                                }))
                              }
                              className={`w-56 ${classesChampCompact}`}
                              placeholder="Facultatif"
                            />
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                <button
                  type="submit"
                  disabled={reception.enCours}
                  className={classesBoutonPrimaire}
                >
                  {reception.enCours ? 'Réception…' : 'Valider la réception'}
                </button>
              </form>
            ) : null}

            {STATUTS_PAYABLES.includes(detail.statut) &&
            Number(restantDu) > 0 ? (
              <form
                onSubmit={(evenement) => void soumettrePaiement(evenement)}
                className="space-y-3 rounded-lg border border-encre-200 bg-encre-50/60 p-4"
              >
                <h3 className="text-sm font-semibold text-encre-900">
                  Enregistrer un paiement
                </h3>
                {paiement.erreur ? <Alerte>{paiement.erreur}</Alerte> : null}
                <div className="grid gap-3 sm:grid-cols-3">
                  <Champ libelle="Montant">
                    <input
                      type="number"
                      min={0.01}
                      step="0.01"
                      required
                      value={paiementMontant}
                      onChange={(evenement) =>
                        setPaiementMontant(evenement.target.value)
                      }
                      className={classesChamp}
                    />
                  </Champ>
                  <Champ libelle="Mode">
                    <select
                      value={paiementMode}
                      onChange={(evenement) => setPaiementMode(evenement.target.value)}
                      className={classesChamp}
                    >
                      <option value="especes">Espèces</option>
                      <option value="virement">Virement</option>
                      <option value="cheque">Chèque</option>
                      <option value="autre">Autre</option>
                    </select>
                  </Champ>
                  <Champ libelle="Date">
                    <input
                      type="date"
                      value={paiementDate}
                      onChange={(evenement) => setPaiementDate(evenement.target.value)}
                      className={classesChamp}
                    />
                  </Champ>
                </div>
                <button
                  type="submit"
                  disabled={paiement.enCours}
                  className={classesBoutonPrimaire}
                >
                  {paiement.enCours ? 'Enregistrement…' : 'Enregistrer le paiement'}
                </button>
              </form>
            ) : null}

            {STATUTS_ANNULABLES.includes(detail.statut) ? (
              <div className="flex items-center gap-3">
                <button
                  type="button"
                  onClick={() => void annuler(detail)}
                  disabled={annulation.enCours}
                  className={classesBoutonDanger}
                >
                  Annuler la commande
                </button>
              </div>
            ) : null}

            {STATUTS_ANNULABLES_PAR_FOURNISSEUR.includes(detail.statut) ? (
              <p className="text-xs text-encre-500">
                Commande acceptée : seul le fournisseur peut désormais
                l’annuler. Contactez-le pour en faire la demande.
              </p>
            ) : null}
          </div>
        </Carte>
      ) : null}
    </div>
  );
}
