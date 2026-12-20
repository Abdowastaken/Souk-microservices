import { useParams } from 'react-router-dom';
import { FicheProduitStocks } from '../../components/catalogue/CatalogueStocks';
import { EnTetePublic, PiedDePage } from '../../components/PublicLayout';

/** Fiche produit publique : les marchands qui le vendent (GET /stock/public/produits/{id}). */
export function ProduitPage() {
  const { produitId } = useParams();

  return (
    <div className="min-h-screen">
      <EnTetePublic />
      <main id="contenu" className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <FicheProduitStocks produitId={produitId} lienRetour="/catalogue" />
      </main>
      <PiedDePage />
    </div>
  );
}
