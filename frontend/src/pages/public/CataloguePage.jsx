import { CatalogueStocks } from '../../components/catalogue/CatalogueStocks';
import { EnTetePublic, PiedDePage } from '../../components/PublicLayout';
import { EnTetePage } from '../../components/ui';
import { TEXTES_PUBLIC } from '../../i18n/textes';

const T = TEXTES_PUBLIC.catalogue;

/**
 * Catalogue public, sans compte : produits en vente chez les marchands, au prix
 * de détail (GET /stock/public/produits). Le catalogue de gros (offres des
 * fournisseurs) reste dans l'espace marchand.
 */
export function CataloguePage() {
  return (
    <div className="min-h-screen">
      <EnTetePublic />
      <main id="contenu" className="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <EnTetePage titre={T.titre} description={T.description} />
        <CatalogueStocks lienProduit={(id) => `/catalogue/${id}`} />
      </main>
      <PiedDePage />
    </div>
  );
}
