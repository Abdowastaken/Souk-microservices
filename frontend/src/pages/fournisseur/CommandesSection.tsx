import { useState } from 'react';
import { commandesApi } from '../../api/commandesApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import type { Commande, StatutCommande } from '../../types/commandes';
import {
  LIBELLES_MODE_LIVRAISON,
  LIBELLES_MODE_PAIEMENT,
  LIBELLES_STATUT_COMMANDE,
  LIBELLES_STATUT_PAIEMENT,
  formaterDate,
  formaterDateHeure,
  formaterKg,
  formaterMontant,
} from '../../i18n/libelles';
import {
  Alerte,
  Badge,
  Carte,
  Chargement,
  EtatVide,
  type Ton,
} from '../../components/ui';
import {
  classesBoutonDanger,
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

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

export function CommandesSection() {
  const [statut, setStatut] = useState<StatutCommande | ''>('');
  const [detailId, setDetailId] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  const { donnees, chargement, erreur, recharger } = useRequete(
    `commandes-fournisseur-${statut}`,
    () => commandesApi.listerCommandes({ statut }),
  );

  const action = useAction(
    async (
      id: string,
      geste: 'accepter' | 'refuser' | 'preparer' | 'expedier' | 'prete' | 'livrer',
    ) => commandesApi.actionCommande(id, geste),
  );
  const annulation = useAction((id: string) => commandesApi.annulerCommande(id));

  const commandes = donnees ?? [];
  const detail = commandes.find((commande) => commande.id === detailId) ?? null;

  async function executer(
    commande: Commande,
    geste: 'accepter' | 'refuser' | 'preparer' | 'expedier' | 'prete' | 'livrer',
  ) {
    setMessage(null);
    const resultat = await action.executer(commande.id, geste);

    if (resultat) {
      setMessage(
        `Commande #${resultat.id} : ${LIBELLES_STATUT_COMMANDE[resultat.statut].toLowerCase()}.`,
      );
      recharger();
    }
  }

  async function annuler(commande: Commande) {
    setMessage(null);
    const resultat = await annulation.executer(commande.id);

    if (resultat) {
      setMessage(`Commande #${resultat.id} annulée.`);
      recharger();
    }
  }

  function actionsPour(commande: Commande) {
    const boutons: Array<{
      libelle: string;
      geste: 'accepter' | 'refuser' | 'preparer' | 'expedier' | 'prete' | 'livrer';
      ton: 'primaire' | 'danger' | 'secondaire';
    }> = [];

    if (commande.statut === 'en_attente') {
      boutons.push(
        { libelle: 'Accepter', geste: 'accepter', ton: 'primaire' },
        { libelle: 'Refuser', geste: 'refuser', ton: 'danger' },
      );
    }

    if (commande.statut === 'acceptee') {
      boutons.push({ libelle: 'Préparer', geste: 'preparer', ton: 'secondaire' });
    }

    if (commande.statut === 'en_preparation') {
      boutons.push(
        commande.mode_livraison === 'livraison'
          ? { libelle: 'Expédier', geste: 'expedier', ton: 'secondaire' }
          : { libelle: 'Prête à récupérer', geste: 'prete', ton: 'secondaire' },
      );
    }

    if (
      commande.statut === 'en_livraison' ||
      commande.statut === 'prete_a_recuperer'
    ) {
      boutons.push({ libelle: 'Marquer livrée', geste: 'livrer', ton: 'primaire' });
    }

    return boutons;
  }

  return (
    <div className="space-y-5">
      <Carte
        titre="Commandes reçues"
        description="Acceptez ou refusez les demandes, puis faites avancer la commande dans le tunnel logistique."
        actions={
          <select
            value={statut}
            onChange={(evenement) =>
              setStatut(evenement.target.value as StatutCommande | '')
            }
            className="rounded-lg border border-encre-300 bg-white px-3 py-2 text-sm"
          >
            <option value="">Tous les statuts</option>
            {(Object.keys(LIBELLES_STATUT_COMMANDE) as StatutCommande[]).map(
              (valeur) => (
                <option key={valeur} value={valeur}>
                  {LIBELLES_STATUT_COMMANDE[valeur]}
                </option>
              ),
            )}
          </select>
        }
      >
        {erreur ? <Alerte>{erreur}</Alerte> : null}
        {action.erreur ? <Alerte>{action.erreur}</Alerte> : null}
        {annulation.erreur ? <Alerte>{annulation.erreur}</Alerte> : null}
        {message ? <Alerte ton="succes">{message}</Alerte> : null}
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
                  <th className={classesTh}>Marchand</th>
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
                    <td className={classesTd}>#{commande.marchand_id}</td>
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
                    <td className={classesTd}>{formaterDateHeure(commande.created_at)}</td>
                    <td className={classesTd}>
                      <div className="flex flex-wrap gap-2">
                        <button
                          type="button"
                          onClick={() =>
                            setDetailId(
                              detailId === commande.id ? null : commande.id,
                            )
                          }
                          className={classesBoutonSecondaire}
                        >
                          Détails
                        </button>
                        {actionsPour(commande).map((bouton) => (
                          <button
                            key={bouton.geste}
                            type="button"
                            onClick={() => void executer(commande, bouton.geste)}
                            disabled={action.enCours}
                            className={
                              bouton.ton === 'primaire'
                                ? classesBoutonPrimaire
                                : bouton.ton === 'danger'
                                  ? classesBoutonDanger
                                  : classesBoutonSecondaire
                            }
                          >
                            {bouton.libelle}
                          </button>
                        ))}
                        {commande.statut === 'acceptee' ||
                        commande.statut === 'en_preparation' ? (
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
        >
          <div className="space-y-4">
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
                  Marchand
                </p>
                <p className="mt-1 font-medium text-encre-900">
                  #{detail.marchand_id}
                </p>
                <p className="text-xs text-encre-500">
                  Marché #{detail.marche_id}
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

            {(detail.paiements ?? []).length > 0 ? (
              <div>
                <h3 className="mb-2 text-sm font-semibold text-encre-900">
                  Paiements reçus
                </h3>
                <ul className="space-y-1 text-sm text-encre-700">
                  {(detail.paiements ?? []).map((paiement) => (
                    <li key={paiement.id}>
                      {formaterMontant(paiement.montant)} —{' '}
                      {LIBELLES_MODE_PAIEMENT[paiement.mode]} le{' '}
                      {formaterDate(paiement.date_paiement)}
                    </li>
                  ))}
                </ul>
              </div>
            ) : null}
          </div>
        </Carte>
      ) : null}
    </div>
  );
}
