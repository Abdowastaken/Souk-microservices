import { useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, ShoppingBasket, Store, Trash2 } from 'lucide-react';
import { messageErreur } from '../../api/client';
import { SaisieQuantite } from '../../components/BoutonAjouterPanier';
import { Alerte, Button, Card, EmptyState, Modal, Skeleton } from '../../components/ui';
import { usePanier } from '../../context/PanierContext';
import { formaterDH, formaterPrixKg } from '../../i18n/libelles';
import { TEXTES_ACHAT, TEXTES_UI } from '../../i18n/textes';
import { classesBoutonPrimaire } from '../../styles/ui';
import { additionner, arrondirAuPas, grouperParMarchand } from './commun';

const T = TEXTES_ACHAT.panier;

/** Ligne du panier : quantité par pas de 0,5 kg, sous-total relu par le serveur. */
function LignePanier({ ligne, onModifier, onRetirer, occupe }) {
  const [saisie, setSaisie] = useState(String(Number(ligne.quantite_kg)));
  const [erreur, setErreur] = useState(null);

  async function valider(valeur) {
    const quantite = arrondirAuPas(valeur);

    if (quantite === Number(ligne.quantite_kg)) {
      return;
    }

    setErreur(null);

    try {
      await onModifier(ligne.stock_id, quantite);
    } catch (e) {
      setErreur(messageErreur(e));
      setSaisie(String(Number(ligne.quantite_kg)));
    }
  }

  return (
    <li className="space-y-2 py-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="min-w-0">
          <p className="font-display text-base font-semibold text-encre-900">{ligne.produit_nom}</p>
          <p className="mt-0.5 text-xs text-encre-500">{ligne.prix_kg ? formaterPrixKg(ligne.prix_kg) : '—'}</p>
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <SaisieQuantite
            valeur={saisie}
            onChange={setSaisie}
            onValider={(v) => void valider(v)}
            max={ligne.quantite_disponible_kg}
            disabled={occupe}
            libelle={ligne.produit_nom}
          />
          <p className="w-28 text-right font-display text-lg font-semibold tabular-nums text-souk-800">
            {ligne.sous_total !== null && ligne.sous_total !== undefined ? formaterDH(ligne.sous_total) : '—'}
          </p>
          <Button
            variante="fantome"
            icone={Trash2}
            onClick={() => onRetirer(ligne.stock_id)}
            disabled={occupe}
            aria-label={T.retirer(ligne.produit_nom)}
          >
            <span className="sr-only sm:not-sr-only">{T.retirerCourt}</span>
          </Button>
        </div>
      </div>
      {ligne.probleme ? <Alerte ton="alerte">{ligne.probleme}</Alerte> : null}
      {erreur ? <Alerte>{erreur}</Alerte> : null}
    </li>
  );
}

function Ligne({ libelle, valeur, fort = false }) {
  return (
    <div className={`flex items-baseline justify-between gap-3 ${fort ? 'text-base' : ''}`}>
      <dt className={fort ? 'font-semibold text-encre-900' : 'text-encre-600'}>{libelle}</dt>
      <dd className={`tabular-nums ${fort ? 'font-display text-xl font-semibold text-souk-800' : 'font-medium'}`}>{valeur}</dd>
    </div>
  );
}

/**
 * Panier (repris de b70cf22) : plusieurs marchands d'un même marché, lignes
 * regroupées par marchand (une commande chacun), prix relus par le backend.
 */
export function PanierPage() {
  const { panier, pret, chargement, erreur, recharger, modifier, retirer, vider } = usePanier();
  const [occupe, setOccupe] = useState(false);
  const [erreurAction, setErreurAction] = useState(null);
  const [confirmerVider, setConfirmerVider] = useState(false);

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

  // Les erreurs de quantité s'affichent sur la ligne : relancées au composant.
  async function modifierLigne(stockId, quantite) {
    setOccupe(true);

    try {
      await modifier(stockId, quantite);
    } finally {
      setOccupe(false);
    }
  }

  if (!pret) {
    return (
      <Card>
        <div className="space-y-3" aria-busy="true">
          <Skeleton className="h-6 w-1/3" />
          <Skeleton className="h-16 w-full" />
          <Skeleton className="h-16 w-full" />
        </div>
      </Card>
    );
  }

  if (erreur && !panier.lignes.length) {
    return (
      <Alerte action={<Button variante="secondaire" onClick={() => void recharger()}>{TEXTES_UI.reessayer}</Button>}>
        {erreur}
      </Alerte>
    );
  }

  const vide = panier.lignes.length === 0;

  if (vide) {
    return (
      <EmptyState
        titre={T.vide}
        description={T.videAide}
        action={
          <Link to="/client" className={classesBoutonPrimaire}>
            <ShoppingBasket aria-hidden="true" className="h-4 w-4" />
            {T.parcourir}
          </Link>
        }
      />
    );
  }

  const bloque = panier.problemes > 0 || occupe || chargement;
  const groupes = grouperParMarchand(panier.lignes);
  const plusieurs = groupes.length > 1;
  const sousTotaux = Object.fromEntries((panier.marchands ?? []).map((m) => [String(m.marchand_id), m.sous_total]));
  const lignesDe = (lignes) =>
    lignes.map((ligne) => (
      <LignePanier
        key={`${ligne.stock_id}-${ligne.quantite_kg}`}
        ligne={ligne}
        occupe={occupe}
        onModifier={modifierLigne}
        onRetirer={(stockId) => void executer(() => retirer(stockId))}
      />
    ));

  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
      <Card
        titre={T.produits(panier.nombre_articles)}
        description={
          <span className="inline-flex items-center gap-1.5">
            <Store aria-hidden="true" className="h-4 w-4" />
            {plusieurs
              ? T.plusieursMarchands(groupes.length)
              : TEXTES_ACHAT.chezMarchand(groupes[0].marchand_nom ?? panier.marchand_nom, groupes[0].marchand_id)}
            {panier.marche_nom ? ` · ${panier.marche_nom}` : ''}
          </span>
        }
      >
        {erreurAction ? <Alerte>{erreurAction}</Alerte> : null}
        {plusieurs ? (
          <div className="space-y-5">
            {groupes.map((groupe) => (
              <section
                key={groupe.marchand_id ?? 'inconnu'}
                aria-labelledby={`panier-marchand-${groupe.marchand_id}`}
                className="rounded-2xl border border-encre-100 bg-creme px-4"
              >
                <header className="flex flex-wrap items-center justify-between gap-2 border-b border-encre-100 py-3">
                  <h3 id={`panier-marchand-${groupe.marchand_id}`} className="inline-flex items-center gap-1.5 text-sm font-semibold text-encre-800">
                    <Store aria-hidden="true" className="h-4 w-4 text-souk-700" />
                    {TEXTES_ACHAT.chezMarchand(groupe.marchand_nom, groupe.marchand_id)}
                  </h3>
                  {sousTotaux[String(groupe.marchand_id)] !== undefined ? (
                    <p className="text-sm tabular-nums text-encre-600">
                      {T.sousTotalMarchand(formaterDH(sousTotaux[String(groupe.marchand_id)]))}
                    </p>
                  ) : null}
                </header>
                <ul className="divide-y divide-encre-100">{lignesDe(groupe.lignes)}</ul>
              </section>
            ))}
          </div>
        ) : (
          <ul className="divide-y divide-encre-100">{lignesDe(panier.lignes)}</ul>
        )}
      </Card>

      <aside className="h-fit space-y-4 rounded-2xl border border-encre-200/70 bg-white p-5 shadow-carte lg:sticky lg:top-24">
        <h2 className="font-display text-lg font-semibold">{T.recapitulatif}</h2>
        <dl className="space-y-2 text-sm">
          <Ligne libelle={T.sousTotal} valeur={formaterDH(panier.sous_total)} />
          <Ligne libelle={T.fraisLivraison} valeur={formaterDH(panier.frais_livraison)} />
          <p className="text-xs text-encre-500">
            {plusieurs && panier.frais_livraison_par_commande
              ? `${T.fraisAide} ${T.fraisParMarchand(formaterDH(panier.frais_livraison_par_commande), groupes.length)}`
              : T.fraisAide}
          </p>
          <div className="space-y-1.5 border-t border-encre-100 pt-3">
            <Ligne fort libelle={T.totalLivraison} valeur={formaterDH(additionner(panier.sous_total, panier.frais_livraison))} />
            <Ligne libelle={T.totalRetrait} valeur={formaterDH(panier.sous_total)} />
          </div>
        </dl>

        {panier.problemes > 0 ? <Alerte ton="alerte">{T.problemes}</Alerte> : null}
        <p className="text-xs text-encre-500">{T.paiement}</p>

        {bloque ? (
          <Button className="w-full" disabled>
            {T.commander}
          </Button>
        ) : (
          <Link to="/client/panier/validation" className={`${classesBoutonPrimaire} w-full`}>
            {T.commander}
            <ArrowRight aria-hidden="true" className="h-4 w-4" />
          </Link>
        )}
        <Button variante="secondaire" className="w-full" disabled={occupe} onClick={() => setConfirmerVider(true)}>
          {T.vider}
        </Button>
      </aside>

      <Modal
        ouvert={confirmerVider}
        titre={T.viderConfirmer}
        description={T.viderTexte}
        onFermer={() => setConfirmerVider(false)}
        pied={
          <>
            <Button variante="secondaire" onClick={() => setConfirmerVider(false)}>{TEXTES_UI.annuler}</Button>
            <Button
              variante="danger"
              icone={Trash2}
              onClick={() => {
                setConfirmerVider(false);
                void executer(vider);
              }}
            >
              {T.vider}
            </Button>
          </>
        }
      />
    </div>
  );
}
