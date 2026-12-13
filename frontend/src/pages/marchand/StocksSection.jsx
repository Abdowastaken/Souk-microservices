import { useState, type FormEvent } from 'react';
import { stockApi } from '../../api/stockApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import type { Stock } from '../../types/stock';
import {
  formaterDateHeure,
  formaterKg,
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

export function StocksSection() {
  const { donnees, chargement, erreur, recharger } = useRequete(
    'stocks-marchand',
    () => stockApi.listerStocks(),
  );

  const [selection, setSelection] = useState<Stock | null>(null);
  const [prix, setPrix] = useState('');
  const [seuil, setSeuil] = useState('');
  const [typeMouvement, setTypeMouvement] = useState<'perte' | 'ajustement'>(
    'perte',
  );
  const [quantiteMouvement, setQuantiteMouvement] = useState('');
  const [motifMouvement, setMotifMouvement] = useState('');
  const [message, setMessage] = useState<string | null>(null);

  const modifier = useAction((id: string, prixVente: string, seuilAlerte: string) =>
    stockApi.modifierStock(id, {
      prix_vente_kg: prixVente,
      seuil_alerte_kg: seuilAlerte,
    }),
  );

  const mouvement = useAction(
    (id: string, type: 'perte' | 'ajustement', quantite: string, motif: string) =>
      stockApi.enregistrerMouvement(id, {
        type,
        quantite_kg: quantite,
        motif: motif || undefined,
      }),
  );

  function ouvrir(stock: Stock) {
    setSelection(stock);
    setPrix(stock.prix_vente_kg);
    setSeuil(stock.seuil_alerte_kg);
    setTypeMouvement('perte');
    setQuantiteMouvement('');
    setMotifMouvement('');
    setMessage(null);
    modifier.reinitialiser();
    mouvement.reinitialiser();
  }

  async function enregistrerParametres(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();

    if (!selection) {
      return;
    }

    setMessage(null);
    const resultat = await modifier.executer(selection.id, prix, seuil);

    if (resultat) {
      setMessage(`Stock « ${resultat.produit_nom} » mis à jour.`);
      setSelection(resultat);
      recharger();
    }
  }

  async function enregistrerMouvement(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();

    if (!selection) {
      return;
    }

    setMessage(null);
    const resultat = await mouvement.executer(
      selection.id,
      typeMouvement,
      quantiteMouvement,
      motifMouvement,
    );

    if (resultat) {
      setMessage(
        `Mouvement « ${typeMouvement} » enregistré : ${formaterKg(resultat.stock.quantite_kg)} kg restants.`,
      );
      setSelection(resultat.stock);
      setQuantiteMouvement('');
      setMotifMouvement('');
      recharger();
    }
  }

  const stocks = donnees?.stocks ?? [];

  return (
    <div className="space-y-5">
      <Carte
        titre="Mon inventaire"
        description={
          donnees?.alertes
            ? `${donnees.alertes} produit(s) sous le seuil d’alerte.`
            : 'Les produits sous seuil sont signalés en jaune.'
        }
      >
        {erreur ? <Alerte>{erreur}</Alerte> : null}
        {message ? <Alerte ton="succes">{message}</Alerte> : null}
        {chargement ? <Chargement /> : null}

        {!chargement && stocks.length === 0 ? (
          <EtatVide>
            Aucun stock : réceptionnez une commande pour l’alimenter.
          </EtatVide>
        ) : null}

        {stocks.length > 0 ? (
          <div className="overflow-x-auto">
            <table className={classesTableau}>
              <thead>
                <tr>
                  <th className={classesTh}>Produit</th>
                  <th className={classesTh}>Quantité</th>
                  <th className={classesTh}>Prix de vente / kg</th>
                  <th className={classesTh}>Seuil d’alerte</th>
                  <th className={classesTh}>État</th>
                  <th className={classesTh}>Mis à jour</th>
                  <th className={classesTh}>Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {stocks.map((stock) => (
                  <tr
                    key={stock.id}
                    className={stock.sous_seuil ? 'bg-amber-50' : undefined}
                  >
                    <td className={classesTd}>
                      <span className="font-medium text-encre-900">
                        {stock.produit_nom}
                      </span>
                    </td>
                    <td className={classesTd}>
                      {formaterKg(stock.quantite_kg)} kg
                    </td>
                    <td className={classesTd}>
                      {formaterMontant(stock.prix_vente_kg)}
                    </td>
                    <td className={classesTd}>
                      {formaterKg(stock.seuil_alerte_kg)} kg
                    </td>
                    <td className={classesTd}>
                      <Badge ton={stock.sous_seuil ? 'alerte' : 'succes'}>
                        {stock.sous_seuil ? 'Sous seuil' : 'OK'}
                      </Badge>
                    </td>
                    <td className={classesTd}>
                      {formaterDateHeure(stock.updated_at)}
                    </td>
                    <td className={classesTd}>
                      <button
                        type="button"
                        onClick={() => ouvrir(stock)}
                        className={classesBoutonSecondaire}
                      >
                        Gérer
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : null}
      </Carte>

      {selection ? (
        <div className="grid gap-5 lg:grid-cols-2">
          <Carte
            titre={`Paramètres — ${selection.produit_nom}`}
            actions={
              <button
                type="button"
                onClick={() => setSelection(null)}
                className={classesBoutonSecondaire}
              >
                Fermer
              </button>
            }
          >
            <form onSubmit={(evenement) => void enregistrerParametres(evenement)} className="space-y-4">
              {modifier.erreur ? <Alerte>{modifier.erreur}</Alerte> : null}
              <Champ libelle="Prix de vente au kg">
                <input
                  type="number"
                  min={0.01}
                  step="0.01"
                  required
                  value={prix}
                  onChange={(evenement) => setPrix(evenement.target.value)}
                  className={classesChamp}
                />
              </Champ>
              <Champ libelle="Seuil d’alerte (kg)">
                <input
                  type="number"
                  min={0}
                  step="0.001"
                  required
                  value={seuil}
                  onChange={(evenement) => setSeuil(evenement.target.value)}
                  className={classesChamp}
                />
              </Champ>
              <button
                type="submit"
                disabled={modifier.enCours}
                className={classesBoutonPrimaire}
              >
                {modifier.enCours ? 'Enregistrement…' : 'Enregistrer'}
              </button>
            </form>
          </Carte>

          <Carte
            titre="Perte ou ajustement"
            description="Une perte est une quantité positive retirée. Un ajustement peut être positif ou négatif."
          >
            <form onSubmit={(evenement) => void enregistrerMouvement(evenement)} className="space-y-4">
              {mouvement.erreur ? <Alerte>{mouvement.erreur}</Alerte> : null}
              <div className="grid gap-4 sm:grid-cols-2">
                <Champ libelle="Type">
                  <select
                    value={typeMouvement}
                    onChange={(evenement) =>
                      setTypeMouvement(
                        evenement.target.value as 'perte' | 'ajustement',
                      )
                    }
                    className={classesChamp}
                  >
                    <option value="perte">Perte</option>
                    <option value="ajustement">Ajustement</option>
                  </select>
                </Champ>
                <Champ
                  libelle="Quantité (kg)"
                  aide={
                    typeMouvement === 'ajustement'
                      ? 'Valeur signée, ex. -2.5 ou 1.25.'
                      : 'Quantité positive retirée du stock.'
                  }
                >
                  <input
                    type="number"
                    step="0.001"
                    required
                    min={typeMouvement === 'perte' ? 0.001 : undefined}
                    value={quantiteMouvement}
                    onChange={(evenement) =>
                      setQuantiteMouvement(evenement.target.value)
                    }
                    className={classesChamp}
                  />
                </Champ>
              </div>
              <Champ libelle="Motif (facultatif)">
                <input
                  value={motifMouvement}
                  onChange={(evenement) => setMotifMouvement(evenement.target.value)}
                  className={classesChamp}
                  placeholder="Produit abîmé, inventaire…"
                />
              </Champ>
              <button
                type="submit"
                disabled={mouvement.enCours}
                className={classesBoutonPrimaire}
              >
                {mouvement.enCours ? 'Enregistrement…' : 'Enregistrer le mouvement'}
              </button>
            </form>
          </Carte>
        </div>
      ) : null}
    </div>
  );
}
