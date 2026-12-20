import { Link } from 'react-router-dom';
import { ArrowRight } from 'lucide-react';
import { photoProduit } from '../config/photosProduits';
import { LIBELLES_CATEGORIE, formaterPrixKg } from '../i18n/libelles';
import { TEXTES_PUBLIC } from '../i18n/textes';
import { Feuille } from './illustrations/Produce';
import { Photo } from './Photo';
import { Badge } from './ui';

const T = TEXTES_PUBLIC.catalogue;

/** Carte d'un produit du catalogue public (GET /catalogue/public/produits). */
export function CarteProduitPublic({ produit }) {
  const photo = photoProduit(produit.nom, produit.id);
  const disponible = produit.nombre_offres > 0;

  return (
    <Link
      to={`/catalogue/${produit.id}`}
      className="group flex min-w-0 flex-col overflow-hidden rounded-2xl border border-encre-200/70 bg-white shadow-carte transition duration-200 hover:-translate-y-0.5 hover:shadow-flottante"
    >
      <div className="relative aspect-[4/3] overflow-hidden bg-kraft">
        {photo ? (
          <Photo
            src={photo}
            alt=""
            className="h-full w-full transition duration-300 group-hover:scale-105"
            repli={<div className="flex h-full items-center justify-center"><Feuille className="h-16 w-16" /></div>}
          />
        ) : (
          <div className="flex h-full items-center justify-center"><Feuille className="h-16 w-16" /></div>
        )}
        <span className="absolute left-3 top-3">
          <Badge ton={produit.categorie === 'fruit' ? 'accent' : 'succes'}>{LIBELLES_CATEGORIE[produit.categorie] ?? produit.categorie}</Badge>
        </span>
      </div>
      <div className="flex flex-1 flex-col p-4">
        <h3 className="font-display text-lg font-semibold">{produit.nom}</h3>
        <p className={`mt-0.5 text-sm ${disponible ? 'text-encre-600' : 'text-encre-500'}`}>{T.offres(produit.nombre_offres)}</p>
        {disponible ? (
          <div className="mt-3 flex items-end justify-between gap-2">
            <div>
              <p className="text-xs text-encre-500">{T.aPartirDe}</p>
              <p className="font-display text-xl font-semibold tabular-nums text-souk-800">{formaterPrixKg(produit.prix_kg.min)}</p>
            </div>
            <p className="text-right text-xs text-encre-500">
              {T.prixMoyen}
              <span className="block font-semibold tabular-nums text-encre-700">{formaterPrixKg(produit.prix_kg.moyen)}</span>
            </p>
          </div>
        ) : null}
        <span className="mt-4 inline-flex items-center gap-1 text-sm font-semibold text-souk-700">
          {T.voir}
          <ArrowRight aria-hidden="true" className="h-4 w-4 transition group-hover:translate-x-0.5" />
        </span>
      </div>
    </Link>
  );
}
