import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { catalogueApi } from '../../api/catalogueApi';
import { messageErreur } from '../../api/client';
import { BoutonAjouterPanier } from '../../components/BoutonAjouterPanier';
import { Alerte, Badge, Carte, Chargement, EtatVide } from '../../components/ui';
import { usePanier } from '../../context/PanierContext';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_QUALITE,
  formaterKg,
  formaterMontant,
} from '../../i18n/libelles';
import {
  classesBoutonDanger,
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesChampCompact,
} from '../../styles/ui';
import { BarreClient } from './BarreClient';
import { TON_QUALITE } from './commun';

/** Ligne du panier : quantité modifiable, sous-total et alerte éventuelle. */
function LignePanier({ ligne, onModifier, onRetirer, occupe }) {
  const [saisie, setSaisie] = useState(String(Number(ligne.quantite_kg)));
  const [erreur, setErreur] = useState(null);

  async function valider() {
    if (Number(saisie) === Number(ligne.quantite_kg) || !(Number(saisie) > 0)) {
      setSaisie(String(Number(ligne.quantite_kg)));
      return;
    }

    setErreur(null);

    try {
      await onModifier(ligne.offre_id, saisie);
    } catch (e) {
      setErreur(messageErreur(e));
      setSaisie(String(Number(ligne.quantite_kg)));
    }
  }

  return (
    <li className="space-y-2 py-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="min-w-0">
          <p className="font-display text-base font-bold text-souk-900">
            {ligne.produit_nom ?? `Offre #${ligne.offre_id}`}
          </p>
          <p className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-encre-500">
            {ligne.qualite ? (
              <Badge ton={TON_QUALITE[ligne.qualite] ?? 'neutre'}>
                {LIBELLES_QUALITE[ligne.qualite] ?? ligne.qualite}
              </Badge>
            ) : null}
            {ligne.prix_kg ? <span>{formaterMontant(ligne.prix_kg)} DH / kg</span> : null}
            {ligne.quantite_min_kg ? <span>min. {formaterKg(ligne.quantite_min_kg)} kg</span> : null}
          </p>
        </div>

        <div className="flex items-center gap-3">
          <label className="flex items-center gap-2 text-xs text-encre-500">
            <span className="sr-only">Quantité en kg</span>
            <input
              type="number"
              min="0"
              step="0.5"
              value={saisie}
              disabled={occupe}
              onChange={(e) => setSaisie(e.target.value)}
              onBlur={valider}
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  e.currentTarget.blur();
                }
              }}
              className={`${classesChampCompact} w-24 text-right`}
            />
            kg
          </label>
          <p className="w-28 text-right font-display text-lg font-extrabold text-souk-800">
            {formaterMontant(ligne.sous_total)}
            <span className="ml-1 text-[10px] font-medium uppercase text-encre-500">DH</span>
          </p>
          <button
            type="button"
            onClick={() => onRetirer(ligne.offre_id)}
            disabled={occupe}
            className={classesBoutonDanger}
            aria-label={`Retirer ${ligne.produit_nom ?? 'cette offre'} du panier`}
          >
            Retirer
          </button>
        </div>
      </div>

      {ligne.probleme ? <Alerte ton="alerte">{ligne.probleme}</Alerte> : null}
      {erreur ? <Alerte>{erreur}</Alerte> : null}
    </li>
  );
}

/** Mini-catalogue pour ajouter des produits sans quitter le panier. */
function AjoutRapide() {
  const [categorie, setCategorie] = useState('');
  const { donnees, chargement, erreur } = useRequete(`offres-client-${categorie}`, () =>
    catalogueApi.listerOffres({ categorie }),
  );
  const offres = donnees ?? [];

  return (
    <Carte
      titre="Ajouter des produits"
      description="Offres disponibles chez les fournisseurs, classées par prix."
      actions={
        <select
          value={categorie}
          onChange={(e) => setCategorie(e.target.value)}
          aria-label="Catégorie"
          className={classesChampCompact}
        >
          <option value="">Toutes les catégories</option>
          <option value="legume">Légumes</option>
          <option value="fruit">Fruits</option>
          <option value="autre">Autres</option>
        </select>
      }
    >
      {erreur ? <Alerte>{erreur}</Alerte> : null}
      {chargement ? <Chargement message="Chargement des offres…" /> : null}
      {!chargement && offres.length === 0 ? <EtatVide>Aucune offre disponible.</EtatVide> : null}

      <ul className="divide-y divide-encre-100">
        {offres.map((offre) => (
          <li key={offre.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
            <div>
              <p className="font-semibold text-souk-900">{offre.produit?.nom ?? `Produit #${offre.produit_id}`}</p>
              <p className="text-xs text-encre-500">
                {formaterMontant(offre.prix_kg)} DH / kg · {formaterKg(offre.quantite_disponible_kg)} kg disponibles ·{' '}
                {LIBELLES_QUALITE[offre.qualite] ?? offre.qualite}
              </p>
            </div>
            <BoutonAjouterPanier offre={offre} />
          </li>
        ))}
      </ul>
    </Carte>
  );
}

export function PanierPage() {
  const { panier, chargement, erreur, modifier, retirer, vider } = usePanier();
  const navigate = useNavigate();
  const [occupe, setOccupe] = useState(false);
  const [erreurAction, setErreurAction] = useState(null);

  async function executer(operation) {
    setOccupe(true);
    setErreurAction(null);

    try {
      await operation();
    } catch (e) {
      setErreurAction(messageErreur(e));
    } finally {
      setOccupe(false);
    }
  }

  // Les erreurs de quantité sont affichées sur la ligne : on les relance au composant.
  const modifierLigne = async (offreId, quantite) => {
    setOccupe(true);

    try {
      await modifier(offreId, quantite);
    } finally {
      setOccupe(false);
    }
  };

  const vide = panier.lignes.length === 0;
  const nombreCommandes = panier.groupes.length;
  const bloque = vide || panier.problemes > 0 || occupe;

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-3xl font-bold text-souk-900">Mon panier</h1>
        <p className="mt-1 text-sm text-encre-600">
          Vérifiez vos produits puis passez commande. Les prix sont ceux du catalogue au moment de la validation.
        </p>
      </div>

      <BarreClient />

      {erreur ? <Alerte>{erreur}</Alerte> : null}
      {erreurAction ? <Alerte>{erreurAction}</Alerte> : null}
      {chargement && vide ? <Chargement message="Chargement du panier…" /> : null}

      <div className="grid gap-5 lg:grid-cols-[1fr_20rem]">
        <div className="space-y-5">
          <Carte titre={`Produits (${panier.nombre_articles})`}>
            {vide && !chargement ? (
              <EtatVide>Votre panier est vide. Ajoutez des produits ci-dessous.</EtatVide>
            ) : (
              <ul className="divide-y divide-encre-100">
                {panier.lignes.map((ligne) => (
                  <LignePanier
                    key={ligne.offre_id}
                    ligne={ligne}
                    occupe={occupe}
                    onModifier={modifierLigne}
                    onRetirer={(offreId) => executer(() => retirer(offreId))}
                  />
                ))}
              </ul>
            )}
          </Carte>

          <AjoutRapide />
        </div>

        <aside className="h-fit space-y-4 rounded-xl border border-encre-200/80 bg-white/90 p-5 shadow-carte lg:sticky lg:top-24">
          <h2 className="font-display text-lg font-semibold text-souk-900">Récapitulatif</h2>

          <dl className="space-y-2 text-sm">
            <div className="flex justify-between">
              <dt className="text-encre-500">Articles</dt>
              <dd className="font-semibold">{panier.nombre_articles}</dd>
            </div>
            <div className="flex justify-between">
              <dt className="text-encre-500">Commandes générées</dt>
              <dd className="font-semibold">{nombreCommandes}</dd>
            </div>
            <div className="flex justify-between border-t border-encre-100 pt-2 text-base">
              <dt className="font-semibold text-souk-900">Total</dt>
              <dd className="font-display text-xl font-extrabold text-souk-800">
                {formaterMontant(panier.total)} DH
              </dd>
            </div>
          </dl>

          {nombreCommandes > 1 ? (
            <Alerte ton="info">
              Vos produits viennent de {nombreCommandes} fournisseurs : une commande sera créée pour chacun.
            </Alerte>
          ) : null}
          {panier.problemes > 0 ? (
            <Alerte ton="alerte">
              Corrigez ou retirez les produits signalés avant de commander.
            </Alerte>
          ) : null}

          <button
            type="button"
            disabled={bloque}
            onClick={() => navigate('/client/commander')}
            className={`${classesBoutonPrimaire} w-full`}
          >
            Passer la commande
          </button>
          <button
            type="button"
            disabled={vide || occupe}
            onClick={() => executer(vider)}
            className={`${classesBoutonSecondaire} w-full`}
          >
            Vider le panier
          </button>
          <p className="text-center text-xs text-encre-500">
            <Link to="/client/commandes" className="underline-offset-2 hover:underline">
              Voir mes commandes
            </Link>
          </p>
        </aside>
      </div>
    </div>
  );
}
