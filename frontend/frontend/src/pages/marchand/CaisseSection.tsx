import { useMemo, useState } from 'react';
import { stockApi } from '../../api/stockApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_STATUT_VENTE,
  formaterDateHeure,
  formaterKg,
  formaterMontant,
  montantLigne,
  totalLignes,
} from '../../i18n/libelles';
import { Alerte, Badge, Carte, Chargement, EtatVide } from '../../components/ui';
import {
  classesBoutonDanger,
  classesBoutonPrimaire,
  classesChampCompact,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

export function CaisseSection() {
  const stocks = useRequete('stocks-caisse', () => stockApi.listerStocks());
  const ventes = useRequete('ventes-caisse', () => stockApi.listerVentes());

  const [quantites, setQuantites] = useState<Record<string, string>>({});
  const [message, setMessage] = useState<string | null>(null);

  const creer = useAction((lignes: { stock_id: string; quantite_kg: string }[]) =>
    stockApi.creerVente({ lignes }),
  );
  const confirmer = useAction((id: string) => stockApi.confirmerVente(id));
  const annuler = useAction((id: string) => stockApi.annulerVente(id));

  const listeStocks = useMemo(
    () => stocks.donnees?.stocks ?? [],
    [stocks.donnees],
  );

  const lignes = useMemo(
    () =>
      listeStocks
        .map((stock) => ({
          stock,
          quantite: quantites[stock.id] ?? '',
        }))
        .filter((ligne) => Number(ligne.quantite) > 0),
    [listeStocks, quantites],
  );

  const total = totalLignes(
    lignes.map((ligne) => ({
      quantite: ligne.quantite,
      prix: ligne.stock.prix_vente_kg,
    })),
  );

  const lignesInsuffisantes = lignes.filter(
    (ligne) => Number(ligne.quantite) > Number(ligne.stock.quantite_kg),
  );

  const panierValide = lignes.length > 0 && lignesInsuffisantes.length === 0;

  function reinitialiserPanier() {
    setQuantites({});
  }

  async function encaisser() {
    setMessage(null);

    if (!panierValide) {
      return;
    }

    const vente = await creer.executer(
      lignes.map((ligne) => ({
        stock_id: ligne.stock.id,
        quantite_kg: ligne.quantite,
      })),
    );

    if (!vente) {
      return;
    }

    const confirmee = await confirmer.executer(vente.id);

    if (confirmee) {
      setMessage(
        `Vente #${confirmee.id} encaissée : ${formaterMontant(confirmee.total)}.`,
      );
      reinitialiserPanier();
      stocks.recharger();
      ventes.recharger();
      return;
    }

    setMessage(
      `La vente #${vente.id} est en brouillon (stock insuffisant). Annulez-la ou corrigez le panier depuis les ventes récentes.`,
    );
    ventes.recharger();
    stocks.recharger();
  }

  async function annulerVente(id: string) {
    setMessage(null);
    const resultat = await annuler.executer(id);

    if (resultat) {
      setMessage(`Vente #${id} annulée.`);
      stocks.recharger();
      ventes.recharger();
    }
  }

  return (
    <div className="space-y-5">
      <Carte
        titre="Point de vente"
        description="Quantités au décimal (0,001 kg), total calculé en direct et alerte si le stock restant est insuffisant."
      >
        {stocks.erreur ? <Alerte>{stocks.erreur}</Alerte> : null}
        {creer.erreur ? <Alerte>{creer.erreur}</Alerte> : null}
        {confirmer.erreur ? (
          <Alerte>{confirmer.erreur}</Alerte>
        ) : null}
        {message ? <Alerte ton="succes">{message}</Alerte> : null}
        {stocks.chargement ? <Chargement /> : null}

        {!stocks.chargement && listeStocks.length === 0 ? (
          <EtatVide>
            Aucun stock disponible. Réceptionnez une commande pour
            l’alimenter.
          </EtatVide>
        ) : null}

        {listeStocks.length > 0 ? (
          <div className="overflow-x-auto">
            <table className={classesTableau}>
              <thead>
                <tr>
                  <th className={classesTh}>Produit</th>
                  <th className={classesTh}>Stock restant</th>
                  <th className={classesTh}>Prix / kg</th>
                  <th className={classesTh}>Quantité à vendre (kg)</th>
                  <th className={classesTh}>Sous-total</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {listeStocks.map((stock) => {
                  const quantite = quantites[stock.id] ?? '';
                  const insuffisant =
                    Number(quantite) > Number(stock.quantite_kg);

                  return (
                    <tr
                      key={stock.id}
                      className={insuffisant ? 'bg-red-50' : undefined}
                    >
                      <td className={classesTd}>
                        <span className="font-medium text-encre-900">
                          {stock.produit_nom}
                        </span>
                      </td>
                      <td className={classesTd}>
                        <span
                          className={
                            stock.sous_seuil
                              ? 'font-semibold text-amber-700'
                              : undefined
                          }
                        >
                          {formaterKg(stock.quantite_kg)} kg
                        </span>
                        {stock.sous_seuil ? (
                          <span className="ml-2">
                            <Badge ton="alerte">Sous seuil</Badge>
                          </span>
                        ) : null}
                      </td>
                      <td className={classesTd}>
                        {formaterMontant(stock.prix_vente_kg)}
                      </td>
                      <td className={classesTd}>
                        <input
                          type="number"
                          min={0}
                          max={Number(stock.quantite_kg)}
                          step="0.001"
                          value={quantite}
                          onChange={(evenement) =>
                            setQuantites((precedent) => ({
                              ...precedent,
                              [stock.id]: evenement.target.value,
                            }))
                          }
                          className={`w-28 ${classesChampCompact}`}
                          placeholder="0.000"
                        />
                        {insuffisant ? (
                          <p className="mt-1 text-xs font-medium text-red-600">
                            Stock insuffisant ({formaterKg(stock.quantite_kg)} kg
                            disponibles).
                          </p>
                        ) : null}
                      </td>
                      <td className={classesTd}>
                        {quantite
                          ? formaterMontant(montantLigne(quantite, stock.prix_vente_kg))
                          : '-'}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        ) : null}

        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-encre-200 bg-encre-50/60 p-3">
          <div className="text-sm">
            <span className="text-encre-500">Total à encaisser :</span>{' '}
            <span className="text-lg font-semibold text-encre-900">
              {formaterMontant(total)}
            </span>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              onClick={reinitialiserPanier}
              disabled={lignes.length === 0}
              className="inline-flex items-center justify-center rounded-lg border border-encre-300 bg-white px-3.5 py-2 text-sm font-medium text-encre-700 transition hover:bg-encre-50 disabled:cursor-not-allowed disabled:opacity-60"
            >
              Vider
            </button>
            <button
              type="button"
              onClick={() => void encaisser()}
              disabled={!panierValide || creer.enCours || confirmer.enCours}
              className={classesBoutonPrimaire}
            >
              {creer.enCours || confirmer.enCours ? 'Encaissement…' : 'Encaisser'}
            </button>
          </div>
        </div>

        {lignesInsuffisantes.length > 0 ? (
          <p className="mt-2 text-sm font-medium text-red-600">
            Corrigez les quantités dépassant le stock avant d’encaisser.
          </p>
        ) : null}
      </Carte>

      <Carte titre="Ventes récentes" description="Annulez une vente en brouillon ou confirmée : le stock est restitué.">
        {ventes.erreur ? <Alerte>{ventes.erreur}</Alerte> : null}
        {annuler.erreur ? <Alerte>{annuler.erreur}</Alerte> : null}
        {ventes.chargement ? <Chargement /> : null}

        {!ventes.chargement && (ventes.donnees ?? []).length === 0 ? (
          <EtatVide>Aucune vente enregistrée.</EtatVide>
        ) : null}

        {(ventes.donnees ?? []).length > 0 ? (
          <div className="overflow-x-auto">
            <table className={classesTableau}>
              <thead>
                <tr>
                  <th className={classesTh}>Vente</th>
                  <th className={classesTh}>Date</th>
                  <th className={classesTh}>Lignes</th>
                  <th className={classesTh}>Total</th>
                  <th className={classesTh}>Statut</th>
                  <th className={classesTh}>Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {(ventes.donnees ?? []).map((vente) => (
                  <tr key={vente.id}>
                    <td className={classesTd}>#{vente.id}</td>
                    <td className={classesTd}>
                      {formaterDateHeure(vente.created_at)}
                    </td>
                    <td className={classesTd}>
                      <div className="max-w-72 whitespace-normal text-xs text-encre-600">
                        {(vente.lignes ?? [])
                          .map(
                            (ligne) =>
                              `${ligne.stock?.produit_nom ?? `Stock #${ligne.stock_id}`} ${formaterKg(ligne.quantite_kg)} kg`,
                          )
                          .join(' · ') || '—'}
                      </div>
                    </td>
                    <td className={classesTd}>{formaterMontant(vente.total)}</td>
                    <td className={classesTd}>
                      <Badge
                        ton={
                          vente.statut === 'confirmee'
                            ? 'succes'
                            : vente.statut === 'annulee'
                              ? 'neutre'
                              : 'alerte'
                        }
                      >
                        {LIBELLES_STATUT_VENTE[vente.statut]}
                      </Badge>
                    </td>
                    <td className={classesTd}>
                      {vente.statut !== 'annulee' ? (
                        <button
                          type="button"
                          onClick={() => void annulerVente(vente.id)}
                          disabled={annuler.enCours}
                          className={classesBoutonDanger}
                        >
                          Annuler
                        </button>
                      ) : (
                        <span className="text-xs text-encre-400">—</span>
                      )}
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
