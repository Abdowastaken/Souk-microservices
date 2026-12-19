import { useState } from 'react';
import { messageErreur } from '../api/client';
import { usePanier } from '../context/PanierContext';
import { formaterKg } from '../i18n/libelles';
import { classesBoutonPrimaire, classesChampCompact } from '../styles/ui';

/**
 * Saisie d'une quantité + bouton « Ajouter au panier » pour une offre du catalogue.
 * Réutilisable dans n'importe quelle carte ou ligne d'offre de l'espace client :
 *   <BoutonAjouterPanier offre={offre} />
 */
export function BoutonAjouterPanier({ offre }) {
  const { ajouter } = usePanier();
  const minimum = Number(offre.quantite_min_kg) || 1;
  const [quantite, setQuantite] = useState(String(minimum));
  const [etat, setEtat] = useState({ enCours: false, erreur: null, ok: false });

  async function soumettre() {
    setEtat({ enCours: true, erreur: null, ok: false });

    try {
      await ajouter(offre.id, quantite);
      setEtat({ enCours: false, erreur: null, ok: true });
      setTimeout(() => setEtat((precedent) => ({ ...precedent, ok: false })), 2000);
    } catch (e) {
      setEtat({ enCours: false, erreur: messageErreur(e), ok: false });
    }
  }

  return (
    <div className="space-y-1">
      <div className="flex items-center gap-2">
        <input
          type="number"
          min={minimum}
          step="0.5"
          value={quantite}
          onChange={(e) => setQuantite(e.target.value)}
          aria-label={`Quantité en kg (minimum ${formaterKg(minimum)})`}
          className={`${classesChampCompact} w-24`}
        />
        <span className="text-xs text-encre-500">kg</span>
        <button
          type="button"
          onClick={soumettre}
          disabled={etat.enCours || !quantite || Number(quantite) <= 0}
          className={classesBoutonPrimaire}
        >
          {etat.ok ? 'Ajouté ✓' : 'Ajouter au panier'}
        </button>
      </div>
      {etat.erreur ? <p className="text-xs text-red-600">{etat.erreur}</p> : null}
    </div>
  );
}
