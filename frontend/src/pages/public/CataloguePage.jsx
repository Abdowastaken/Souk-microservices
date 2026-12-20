import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { ChevronLeft, ChevronRight, Search, X } from 'lucide-react';
import { catalogueApi } from '../../api/catalogueApi';
import { useRequete } from '../../hooks/useRequete';
import { LIBELLES_CATEGORIE } from '../../i18n/libelles';
import { TEXTES_PUBLIC, TEXTES_UI } from '../../i18n/textes';
import { CarteProduitPublic } from '../../components/CarteProduitPublic';
import { EnTetePublic, PiedDePage } from '../../components/PublicLayout';
import { Alerte, Button, EmptyState, EnTetePage, Select, Skeleton } from '../../components/ui';
import { classesChamp, classesLibelle } from '../../styles/ui';

const T = TEXTES_PUBLIC.catalogue;
const PAR_PAGE = 12;
const DELAI_RECHERCHE_MS = 300;

/** Catalogue public, sans compte : GET /catalogue/public/produits (filtres dans l'URL). */
export function CataloguePage() {
  const [parametres, setParametres] = useSearchParams();
  const q = parametres.get('q') ?? '';
  const categorie = parametres.get('categorie') ?? '';
  const tri = parametres.get('tri') ?? 'nom';
  const page = Math.max(1, Number(parametres.get('page')) || 1);
  const [saisie, setSaisie] = useState(q);

  function modifier(changements) {
    const suivant = new URLSearchParams(parametres);

    for (const [cle, valeur] of Object.entries(changements)) {
      if (valeur === '' || valeur === null || (cle === 'page' && valeur === 1) || (cle === 'tri' && valeur === 'nom')) {
        suivant.delete(cle);
      } else {
        suivant.set(cle, String(valeur));
      }
    }

    setParametres(suivant, { replace: true });
  }

  useEffect(() => {
    if (saisie.trim() === q) {
      return undefined;
    }

    const minuteur = window.setTimeout(() => {
      const suivant = new URLSearchParams(parametres);
      if (saisie.trim()) {
        suivant.set('q', saisie.trim());
      } else {
        suivant.delete('q');
      }
      suivant.delete('page');
      setParametres(suivant, { replace: true });
    }, DELAI_RECHERCHE_MS);

    return () => window.clearTimeout(minuteur);
  }, [saisie, q, parametres, setParametres]);

  const requete = useRequete(`catalogue-public-${q}-${categorie}-${tri}-${page}`, (signal) =>
    catalogueApi.produitsPublics({ q, categorie, tri, page, par_page: PAR_PAGE }, signal),
  );
  const produits = requete.donnees?.produits ?? [];
  const pagination = requete.donnees?.pagination;
  const filtresActifs = Boolean(q || categorie || tri !== 'nom');

  return (
    <div className="min-h-screen">
      <EnTetePublic />
      <main id="contenu" className="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <EnTetePage titre={T.titre} description={T.description} />

        <form
          role="search"
          onSubmit={(e) => e.preventDefault()}
          className="grid gap-4 rounded-2xl border border-encre-200/70 bg-white p-4 shadow-sm sm:grid-cols-[2fr_1fr_1fr] sm:p-5"
        >
          <div>
            <label htmlFor="recherche-produit" className={classesLibelle}>{T.recherche}</label>
            <div className="relative">
              <Search aria-hidden="true" className="pointer-events-none absolute left-3.5 top-1/2 mt-0.5 h-4 w-4 -translate-y-1/2 text-encre-500" />
              <input
                id="recherche-produit"
                type="search"
                value={saisie}
                maxLength={100}
                onChange={(e) => setSaisie(e.target.value)}
                placeholder={T.recherchePlaceholder}
                className={`${classesChamp} pl-10`}
              />
            </div>
          </div>
          <Select
            libelle={T.categorie}
            value={categorie}
            onChange={(e) => modifier({ categorie: e.target.value, page: 1 })}
            placeholder={T.toutes}
            options={Object.entries(LIBELLES_CATEGORIE).map(([valeur, libelle]) => ({ valeur, libelle }))}
          />
          <Select
            libelle={T.tri}
            value={tri}
            onChange={(e) => modifier({ tri: e.target.value, page: 1 })}
            options={Object.entries(T.tris).map(([valeur, libelle]) => ({ valeur, libelle }))}
          />
        </form>

        <div className="flex min-h-9 flex-wrap items-center justify-between gap-3">
          <p className="text-sm font-medium text-encre-600" aria-live="polite">
            {pagination ? T.resultats(pagination.total) : null}
          </p>
          {filtresActifs ? (
            <Button
              variante="fantome"
              icone={X}
              onClick={() => {
                setSaisie('');
                setParametres(new URLSearchParams(), { replace: true });
              }}
            >
              {T.effacer}
            </Button>
          ) : null}
        </div>

        {requete.erreur ? (
          <Alerte action={<Button variante="secondaire" onClick={requete.recharger}>{TEXTES_UI.reessayer}</Button>}>
            {requete.erreur}
          </Alerte>
        ) : requete.chargement ? (
          <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" aria-busy="true">
            {Array.from({ length: 8 }, (_, i) => (
              <div key={i} className="overflow-hidden rounded-2xl border border-encre-200/70 bg-white">
                <Skeleton className="aspect-[4/3] w-full rounded-none" />
                <div className="space-y-2 p-4">
                  <Skeleton className="h-5 w-2/3" />
                  <Skeleton className="h-4 w-1/2" />
                </div>
              </div>
            ))}
          </div>
        ) : produits.length === 0 ? (
          <EmptyState titre={T.aucunResultat} description={T.aucunResultatAide} />
        ) : (
          <ul className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            {produits.map((produit) => (
              <li key={produit.id} className="flex">
                <CarteProduitPublic produit={produit} />
              </li>
            ))}
          </ul>
        )}

        {pagination && pagination.derniere_page > 1 ? (
          <nav aria-label="Pagination" className="flex items-center justify-center gap-3">
            <Button variante="secondaire" icone={ChevronLeft} disabled={page <= 1} onClick={() => modifier({ page: page - 1 })}>
              {TEXTES_UI.precedent}
            </Button>
            <span className="text-sm font-medium text-encre-700">{TEXTES_UI.page(pagination.page, pagination.derniere_page)}</span>
            <Button
              variante="secondaire"
              disabled={page >= pagination.derniere_page}
              onClick={() => modifier({ page: page + 1 })}
            >
              {TEXTES_UI.suivant}
              <ChevronRight aria-hidden="true" className="h-4 w-4" />
            </Button>
          </nav>
        ) : null}
      </main>
      <PiedDePage />
    </div>
  );
}
