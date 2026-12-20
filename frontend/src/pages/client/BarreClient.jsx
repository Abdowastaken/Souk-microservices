import { Link, useLocation } from 'react-router-dom';
import { ClipboardList, ShoppingBasket, ShoppingCart } from 'lucide-react';
import { usePanier } from '../../context/PanierContext';
import { SECTIONS_PAR_ROLE, TEXTES_UI } from '../../i18n/textes';

const LIBELLES = Object.fromEntries(SECTIONS_PAR_ROLE.client);
const LIENS = [
  { vers: '/client', cle: 'achats', icone: ShoppingBasket },
  { vers: '/client/panier', cle: 'panier', icone: ShoppingCart, avecCompteur: true },
  { vers: '/client/commandes', cle: 'commandes', icone: ClipboardList },
];

/**
 * Raccourcis d'achat de l'espace client (repris de b70cf22) : produits,
 * panier avec compteur et commandes. Utile sur mobile, où la barre latérale
 * est repliée dans un tiroir.
 */
export function BarreClient() {
  const { nombreArticles } = usePanier();
  const segment = useLocation().pathname.split('/').filter(Boolean)[1] ?? 'achats';

  return (
    <nav aria-label={TEXTES_UI.sections} className="flex gap-1 overflow-x-auto rounded-xl border border-encre-200/70 bg-white p-1 shadow-sm">
      {LIENS.map(({ vers, cle, icone: Icone, avecCompteur }) => (
        <Link
          key={cle}
          to={vers}
          aria-current={segment === cle ? 'page' : undefined}
          className={`inline-flex items-center gap-2 whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-semibold transition ${
            segment === cle ? 'bg-souk-600 text-white shadow-sm' : 'text-encre-600 hover:bg-souk-50 hover:text-souk-800'
          }`}
        >
          <Icone aria-hidden="true" className="h-4 w-4" />
          {LIBELLES[cle]}
          {avecCompteur && nombreArticles > 0 ? (
            <span className="inline-flex min-w-5 items-center justify-center rounded-full bg-agrume-500 px-1.5 text-xs font-bold text-encre-900">
              {nombreArticles}
            </span>
          ) : null}
        </Link>
      ))}
    </nav>
  );
}
