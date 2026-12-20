import { PhotoOffre } from '../../components/PhotosOffre';
import { Badge } from '../../components/ui';
import { LIBELLES_QUALITE, formaterDate, formaterKg, formaterMontant } from '../../i18n/libelles';
import { NIVEAUX_QUALITE } from '../../lib/qualite';
import { classesBoutonPrimaire, classesChampCompact } from '../../styles/ui';

const STYLE_QUALITE = {
  extra: 'bg-agrume-400 text-souk-900',
  premiere: 'bg-souk-700 text-white',
  deuxieme: 'bg-encre-200 text-encre-800',
};

export function Etoiles({ qualite }) {
  const niveau = NIVEAUX_QUALITE.find((n) => n.cle === qualite);
  const pleines = niveau?.etoiles ?? 0;

  return (
    <span className="tracking-widest" aria-hidden="true">
      {'★'.repeat(pleines)}
      <span className="opacity-30">{'★'.repeat(3 - pleines)}</span>
    </span>
  );
}

/**
 * Carte d'offre du catalogue marchand : photo, rang dans le classement qualité,
 * prix, conditions et saisie de la quantité. La logique (panier, contrôles) reste
 * dans OffresSection : cette carte ne fait qu'afficher et relayer les événements.
 */
export function CarteOffre({ offre, rang, quantite, onQuantite, onAjouter, dansPanier }) {
  const nom = offre.produit?.nom ?? `Produit #${offre.produit_id}`;

  return (
    <article className="group/carte flex flex-col overflow-hidden rounded-2xl border border-encre-200/80 bg-white shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-carte">
      <div className="relative">
        <PhotoOffre offre={offre} />
        <span
          className={`absolute left-3 top-3 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide shadow ${STYLE_QUALITE[offre.qualite] ?? STYLE_QUALITE.deuxieme}`}
        >
          <Etoiles qualite={offre.qualite} /> {LIBELLES_QUALITE[offre.qualite] ?? offre.qualite}
        </span>
        <span
          title="Rang dans le classement par qualité"
          className="absolute right-3 top-3 flex h-8 min-w-8 items-center justify-center rounded-full bg-white/95 px-2 text-xs font-extrabold text-souk-800 shadow"
        >
          #{rang}
        </span>
      </div>

      <div className="flex flex-1 flex-col gap-3 p-4">
        <div className="flex items-start justify-between gap-3">
          <div>
            <h3 className="font-display text-lg font-bold leading-tight text-souk-900">{nom}</h3>
            <p className="text-xs text-encre-500">Fournisseur #{offre.fournisseur_id}</p>
          </div>
          <p className="shrink-0 text-right font-display text-2xl font-extrabold leading-none text-souk-800">
            {formaterMontant(offre.prix_kg)}
            <span className="block text-[10px] font-medium uppercase tracking-wide text-encre-500">DH / kg</span>
          </p>
        </div>

        <dl className="grid grid-cols-2 gap-2 rounded-lg bg-kraft/60 p-2.5 text-xs">
          <div>
            <dt className="text-encre-500">Disponible</dt>
            <dd className="font-semibold text-encre-900">{formaterKg(offre.quantite_disponible_kg)} kg</dd>
          </div>
          <div>
            <dt className="text-encre-500">Minimum</dt>
            <dd className="font-semibold text-encre-900">{formaterKg(offre.quantite_min_kg)} kg</dd>
          </div>
          {offre.date_disponibilite ? (
            <div className="col-span-2">
              <dt className="text-encre-500">Disponible à partir du</dt>
              <dd className="font-semibold text-encre-900">{formaterDate(offre.date_disponibilite)}</dd>
            </div>
          ) : null}
        </dl>

        <div className="mt-auto flex items-end gap-2">
          <label className="block flex-1">
            <span className="text-[10px] font-semibold uppercase tracking-wider text-encre-500">Quantité (kg)</span>
            <input
              type="number"
              min={0}
              step="0.001"
              value={quantite}
              onChange={(e) => onQuantite(e.target.value)}
              placeholder="0.000"
              className={classesChampCompact}
            />
          </label>
          <button type="button" onClick={onAjouter} className={`${classesBoutonPrimaire} !px-3.5`}>
            {dansPanier ? 'Mettre à jour' : 'Ajouter'}
          </button>
        </div>
        {dansPanier ? <Badge ton="succes">Dans le panier</Badge> : null}
      </div>
    </article>
  );
}
