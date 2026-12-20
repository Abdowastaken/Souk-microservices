import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Check, LogIn, Minus, Plus, ShoppingCart } from 'lucide-react';
import { ErreurApi, messageErreur } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { usePanier } from '../context/PanierContext';
import { useToast } from '../context/ToastContext';
import { formaterNombre } from '../i18n/libelles';
import { TEXTES_ACHAT } from '../i18n/textes';
import { PAS_KG, arrondirAuPas } from '../pages/client/commun';
import { classesBoutonSecondaire } from '../styles/ui';
import { Button, Modal } from './ui';

const T = TEXTES_ACHAT;

/** Champ quantité par pas de 0,5 kg, avec boutons − et +. */
export function SaisieQuantite({ valeur, onChange, max, disabled, libelle = T.quantite, onValider }) {
  const nombre = Number(valeur) || PAS_KG;
  const plafond = max ? Number(max) : Infinity;

  return (
    <div className="inline-flex items-center rounded-xl border border-encre-200 bg-white">
      <button
        type="button"
        onClick={() => onChange(String(Math.max(PAS_KG, nombre - PAS_KG)))}
        disabled={disabled || nombre <= PAS_KG}
        aria-label={T.moins}
        className="flex h-11 w-11 items-center justify-center rounded-l-xl text-encre-700 transition hover:bg-encre-50 disabled:opacity-40"
      >
        <Minus aria-hidden="true" className="h-4 w-4" />
      </button>
      <label className="flex items-center gap-1 px-1">
        <span className="sr-only">{libelle} (kg)</span>
        <input
          type="number"
          inputMode="decimal"
          min={PAS_KG}
          step={PAS_KG}
          max={Number.isFinite(plafond) ? plafond : undefined}
          value={valeur}
          disabled={disabled}
          onChange={(e) => onChange(e.target.value)}
          onBlur={() => {
            const arrondi = String(arrondirAuPas(valeur));
            onChange(arrondi);
            onValider?.(arrondi);
          }}
          onKeyDown={(e) => {
            if (e.key === 'Enter') {
              e.currentTarget.blur();
            }
          }}
          className="w-14 border-0 bg-transparent py-2 text-center text-sm font-semibold tabular-nums text-encre-900 focus:outline-none focus:ring-0"
        />
        <span className="text-xs text-encre-500">kg</span>
      </label>
      <button
        type="button"
        onClick={() => {
          const suivant = String(Math.min(plafond, nombre + PAS_KG));
          onChange(suivant);
          onValider?.(suivant);
        }}
        disabled={disabled || nombre + PAS_KG > plafond}
        aria-label={T.plus}
        className="flex h-11 w-11 items-center justify-center rounded-r-xl text-encre-700 transition hover:bg-encre-50 disabled:opacity-40"
      >
        <Plus aria-hidden="true" className="h-4 w-4" />
      </button>
    </div>
  );
}

/**
 * « Ajouter au panier » pour un stock de marchand (GET /stock/public/produits).
 * Visiteur : invitation à se connecter. Autre rôle : rien à acheter.
 * 409 panier_autre_marche (produit d'un autre marché) : modale pour garder
 * le panier ou le remplacer. Plusieurs marchands d'un même marché : accepté.
 */
export function BoutonAjouterPanier({ stock }) {
  const { utilisateur } = useAuth();
  const { estClient, ajouter, vider } = usePanier();
  const { afficher } = useToast();
  const [quantite, setQuantite] = useState(String(PAS_KG));
  const [enCours, setEnCours] = useState(false);
  const [erreur, setErreur] = useState(null);
  const [ajoute, setAjoute] = useState(false);
  const [conflit, setConflit] = useState(false);

  if (!utilisateur) {
    return (
      <div className="flex flex-wrap gap-2">
        <Link to="/login" className={classesBoutonSecondaire}>
          <LogIn aria-hidden="true" className="h-4 w-4" />
          {T.connecterPourAcheter}
        </Link>
      </div>
    );
  }

  if (!estClient) {
    return <p className="text-xs text-encre-500">{T.reserveClients}</p>;
  }

  const disponible = Number(stock.quantite_disponible_kg);
  const quantiteValide = arrondirAuPas(quantite);

  async function envoyer() {
    setEnCours(true);
    setErreur(null);

    try {
      await ajouter(stock.stock_id, quantiteValide);
      setAjoute(true);
      afficher(T.ajouteToast(stock.produit_nom));
      window.setTimeout(() => setAjoute(false), 2000);
    } catch (e) {
      if (e instanceof ErreurApi && e.code === 'panier_autre_marche') {
        setConflit(true);
      } else {
        setErreur(messageErreur(e));
      }
    } finally {
      setEnCours(false);
    }
  }

  async function remplacer() {
    setConflit(false);
    setEnCours(true);

    try {
      await vider();
    } catch (e) {
      setErreur(messageErreur(e));
      setEnCours(false);
      return;
    }

    await envoyer();
  }

  return (
    <div className="space-y-2">
      <div className="flex flex-wrap items-center gap-2">
        <SaisieQuantite valeur={quantite} onChange={setQuantite} max={disponible} disabled={enCours} />
        <Button
          icone={ajoute ? Check : ShoppingCart}
          enCours={enCours}
          disabled={quantiteValide > disponible}
          onClick={() => void envoyer()}
          aria-label={`${T.ajouter} : ${stock.produit_nom}, ${formaterNombre(quantiteValide, 1)} kg`}
        >
          {ajoute ? T.ajoute : T.ajouter}
        </Button>
      </div>
      {erreur ? (
        <p role="alert" className="text-xs font-medium text-tomate-700">{erreur}</p>
      ) : null}

      <Modal
        ouvert={conflit}
        titre={T.autreMarche.titre}
        description={T.autreMarche.texte}
        onFermer={() => setConflit(false)}
        pied={
          <>
            <Button variante="secondaire" onClick={() => setConflit(false)}>{T.autreMarche.garder}</Button>
            <Button variante="accent" onClick={() => void remplacer()}>{T.autreMarche.remplacer}</Button>
          </>
        }
      />
    </div>
  );
}
