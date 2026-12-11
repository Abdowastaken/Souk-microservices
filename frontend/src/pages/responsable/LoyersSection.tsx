import { useState } from 'react';
import { marcheApi } from '../../api/marcheApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import type { StatutLoyer } from '../../types/marche';
import {
  LIBELLES_STATUT_LOYER,
  dateDuJour,
  formaterDate,
  formaterMontant,
  moisCourant,
} from '../../i18n/libelles';
import { Alerte, Badge, Carte, Chargement, EtatVide } from '../../components/ui';
import {
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

export function LoyersSection({ marcheId }: { marcheId: string }) {
  const [mois, setMois] = useState(moisCourant());
  const [statut, setStatut] = useState<StatutLoyer | ''>('');
  const [message, setMessage] = useState<string | null>(null);

  const { donnees, chargement, erreur, recharger } = useRequete(
    `loyers-${marcheId}-${mois}-${statut}`,
    () => marcheApi.listerLoyers(marcheId, { mois: mois || undefined, statut }),
  );

  const generer = useAction(() => marcheApi.genererLoyers(marcheId, mois));
  const payer = useAction((id: string, cible: StatutLoyer) =>
    marcheApi.modifierLoyer(
      id,
      cible,
      cible === 'paye' ? dateDuJour() : undefined,
    ),
  );

  async function genererLoyers() {
    setMessage(null);
    const resultat = await generer.executer();

    if (resultat) {
      setMessage(
        `${resultat.loyers_crees} loyer(s) créé(s), ${resultat.loyers_existants} déjà existant(s).`,
      );
      recharger();
    }
  }

  async function changerStatut(id: string, cible: StatutLoyer) {
    setMessage(null);
    const resultat = await payer.executer(id, cible);

    if (resultat) {
      setMessage(`Loyer marqué « ${LIBELLES_STATUT_LOYER[cible]} ».`);
      recharger();
    }
  }

  const loyers = donnees ?? [];

  return (
    <Carte
      titre="Loyers mensuels"
      description="La génération est idempotente : un loyer déjà créé pour une boutique et un mois n’est pas dupliqué."
      actions={
        <div className="flex flex-wrap items-center gap-2">
          <input
            type="month"
            value={mois}
            onChange={(evenement) => setMois(evenement.target.value)}
            className="rounded-lg border border-encre-300 bg-white px-3 py-2 text-sm"
          />
          <select
            value={statut}
            onChange={(evenement) =>
              setStatut(evenement.target.value as StatutLoyer | '')
            }
            className="rounded-lg border border-encre-300 bg-white px-3 py-2 text-sm"
          >
            <option value="">Tous les statuts</option>
            <option value="a_payer">À payer</option>
            <option value="paye">Payé</option>
            <option value="en_retard">En retard</option>
          </select>
          <button
            type="button"
            onClick={() => void genererLoyers()}
            disabled={generer.enCours || !mois}
            className={classesBoutonPrimaire}
          >
            {generer.enCours ? 'Génération…' : 'Générer les loyers'}
          </button>
        </div>
      }
    >
      {erreur ? <Alerte>{erreur}</Alerte> : null}
      {generer.erreur ? <Alerte>{generer.erreur}</Alerte> : null}
      {payer.erreur ? <Alerte>{payer.erreur}</Alerte> : null}
      {message ? <Alerte ton="succes">{message}</Alerte> : null}
      {chargement ? <Chargement /> : null}

      {!chargement && loyers.length === 0 ? (
        <EtatVide>Aucun loyer pour ce filtre.</EtatVide>
      ) : null}

      {loyers.length > 0 ? (
        <div className="overflow-x-auto">
          <table className={classesTableau}>
            <thead>
              <tr>
                <th className={classesTh}>Boutique</th>
                <th className={classesTh}>Mois</th>
                <th className={classesTh}>Montant</th>
                <th className={classesTh}>Statut</th>
                <th className={classesTh}>Payé le</th>
                <th className={classesTh}>Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-encre-100">
              {loyers.map((loyer) => (
                <tr key={loyer.id}>
                  <td className={classesTd}>
                    <span className="font-medium text-encre-900">
                      {loyer.boutique?.numero ?? `Boutique #${loyer.boutique_id}`}
                    </span>
                    {loyer.boutique?.nom_commerce ? (
                      <span className="ml-2 text-xs text-encre-500">
                        {loyer.boutique.nom_commerce}
                      </span>
                    ) : null}
                  </td>
                  <td className={classesTd}>{loyer.mois.slice(0, 7)}</td>
                  <td className={classesTd}>{formaterMontant(loyer.montant)}</td>
                  <td className={classesTd}>
                    <Badge
                      ton={
                        loyer.statut === 'paye'
                          ? 'succes'
                          : loyer.statut === 'en_retard'
                            ? 'danger'
                            : 'alerte'
                      }
                    >
                      {LIBELLES_STATUT_LOYER[loyer.statut]}
                    </Badge>
                  </td>
                  <td className={classesTd}>{formaterDate(loyer.date_paiement)}</td>
                  <td className={classesTd}>
                    {loyer.statut !== 'paye' ? (
                      <button
                        type="button"
                        onClick={() => void changerStatut(loyer.id, 'paye')}
                        disabled={payer.enCours}
                        className={classesBoutonPrimaire}
                      >
                        Marquer payé
                      </button>
                    ) : (
                      <button
                        type="button"
                        onClick={() => void changerStatut(loyer.id, 'a_payer')}
                        disabled={payer.enCours}
                        className={classesBoutonSecondaire}
                      >
                        Remettre à payer
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : null}
    </Carte>
  );
}
