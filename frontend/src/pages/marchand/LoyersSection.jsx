import { useState } from 'react';
import { marcheApi } from '../../api/marcheApi';
import { useRequete } from '../../hooks/useRequete';
import type { StatutLoyer } from '../../types/marche';
import {
  LIBELLES_STATUT_LOYER,
  formaterDate,
  formaterMontant,
} from '../../i18n/libelles';
import { Alerte, Badge, Carte, Chargement, EtatVide } from '../../components/ui';
import {
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

export function LoyersMarchandSection() {
  const [statut, setStatut] = useState<StatutLoyer | ''>('');
  const { donnees, chargement, erreur } = useRequete(
    `loyers-marchand-${statut}`,
    () => marcheApi.mesLoyers({ statut }),
  );

  const loyers = donnees ?? [];

  return (
    <Carte
      titre="Loyers de mes boutiques"
      description="Statut des loyers mensuels rattachés à vos boutiques."
      actions={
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
      }
    >
      {erreur ? <Alerte>{erreur}</Alerte> : null}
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
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : null}
    </Carte>
  );
}
