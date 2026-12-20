import { useEffect, useMemo, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { ArrowLeft, ArrowRight, ChevronLeft, ChevronRight, MapPin, Search, Store, X } from 'lucide-react';
import { marcheApi } from '../../api/marcheApi';
import { stockApi } from '../../api/stockApi';
import { photoProduit } from '../../config/photosProduits';
import { useRequete } from '../../hooks/useRequete';
import { LIBELLES_CATEGORIE, formaterKg, formaterPrixKg } from '../../i18n/libelles';
import { TEXTES_ACHAT, TEXTES_PUBLIC, TEXTES_UI } from '../../i18n/textes';
import { classesChamp, classesLibelle } from '../../styles/ui';
import { BoutonAjouterPanier } from '../BoutonAjouterPanier';
import { Feuille } from '../illustrations/Produce';
import { Photo } from '../Photo';
import { Alerte, Badge, Button, Card, EmptyState, Select, Skeleton } from '../ui';

const T = TEXTES_PUBLIC.catalogue;
const A = TEXTES_ACHAT;
const PAR_PAGE = 12;
const DELAI_RECHERCHE_MS = 300;

/** Marchés publics (id → { nom, ville }), pour le filtre et le libellé des cartes. */
function useMarchesPublics() {
  const requete = useRequete('marches-publics', () => marcheApi.listerMarchesPublics());
  const marches = useMemo(() => requete.donnees ?? [], [requete.donnees]);
  const parId = useMemo(() => Object.fromEntries(marches.map((m) => [String(m.id), m])), [marches]);

  return { marches, parId };
}

function VignetteProduit({ nom, cle, className = '' }) {
  const photo = photoProduit(nom, cle);
  const repli = <div className="flex h-full items-center justify-center"><Feuille className="h-14 w-14" /></div>;

  return (
    <div className={`overflow-hidden bg-kraft ${className}`}>
      {photo ? <Photo src={photo} alt="" className="h-full w-full" repli={repli} /> : repli}
    </div>
  );
}

function Vendeur({ stock, marches }) {
  const nomMarche = stock.marche_nom ?? marches[String(stock.marche_id)]?.nom;

  return (
    <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-encre-600">
      <span className="inline-flex items-center gap-1">
        <Store aria-hidden="true" className="h-3.5 w-3.5" />
        {A.marchand(stock.marchand_nom, stock.marchand_id)}
      </span>
      {nomMarche ? (
        <span className="inline-flex items-center gap-1">
          <MapPin aria-hidden="true" className="h-3.5 w-3.5" />
          {nomMarche}
        </span>
      ) : null}
    </p>
  );
}

/** Carte d'un produit en vente chez un marchand (un stock), avec ajout au panier. */
export function CarteStock({ stock, marches, lienProduit }) {
  return (
    <article className="flex min-w-0 flex-1 flex-col overflow-hidden rounded-2xl border border-encre-200/70 bg-white shadow-carte">
      <div className="relative">
        <VignetteProduit nom={stock.produit_nom} cle={stock.produit_id} className="aspect-[4/3]" />
        {stock.categorie ? (
          <span className="absolute left-3 top-3">
            <Badge ton={stock.categorie === 'fruit' ? 'accent' : 'succes'}>{LIBELLES_CATEGORIE[stock.categorie] ?? stock.categorie}</Badge>
          </span>
        ) : null}
      </div>
      <div className="flex flex-1 flex-col gap-3 p-4">
        <div>
          <h3 className="font-display text-lg font-semibold">
            {lienProduit ? (
              <Link to={lienProduit(stock.produit_id)} className="hover:text-souk-700 hover:underline">{stock.produit_nom}</Link>
            ) : (
              stock.produit_nom
            )}
          </h3>
          <Vendeur stock={stock} marches={marches} />
        </div>
        <div className="flex items-end justify-between gap-2">
          <p className="font-display text-2xl font-semibold tabular-nums text-souk-800">{formaterPrixKg(stock.prix_vente_kg)}</p>
          <p className="text-right text-xs text-encre-500">{A.disponible(formaterKg(stock.quantite_disponible_kg))}</p>
        </div>
        <div className="mt-auto space-y-3">
          <BoutonAjouterPanier stock={stock} />
          {lienProduit ? (
            <Link to={lienProduit(stock.produit_id)} className="inline-flex items-center gap-1 text-sm font-semibold text-souk-700 hover:underline">
              {A.voirProduit}
              <ArrowRight aria-hidden="true" className="h-4 w-4" />
            </Link>
          ) : null}
        </div>
      </div>
    </article>
  );
}

export function GrilleSquelettes({ nombre = 8 }) {
  return (
    <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" aria-busy="true">
      {Array.from({ length: nombre }, (_, i) => (
        <div key={i} className="overflow-hidden rounded-2xl border border-encre-200/70 bg-white">
          <Skeleton className="aspect-[4/3] w-full rounded-none" />
          <div className="space-y-2 p-4">
            <Skeleton className="h-5 w-2/3" />
            <Skeleton className="h-4 w-1/2" />
          </div>
        </div>
      ))}
    </div>
  );
}

/**
 * Catalogue au détail : GET /stock/public/produits (prix des marchands),
 * filtres dans l'URL (marche, q, categorie, tri, page). Utilisé sur /catalogue
 * et dans l'espace client.
 */
export function CatalogueStocks({ lienProduit }) {
  const [parametres, setParametres] = useSearchParams();
  const q = parametres.get('q') ?? '';
  const categorie = parametres.get('categorie') ?? '';
  const marche = parametres.get('marche') ?? '';
  const tri = parametres.get('tri') ?? 'nom';
  const page = Math.max(1, Number(parametres.get('page')) || 1);
  const [saisie, setSaisie] = useState(q);
  const { marches, parId } = useMarchesPublics();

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

  const requete = useRequete(`stock-public-${marche}-${q}-${categorie}-${tri}-${page}`, (signal) =>
    stockApi.produitsPublics({ marche_id: marche, q, categorie, tri, page, par_page: PAR_PAGE }, signal),
  );
  const stocks = requete.donnees?.produits ?? [];
  const pagination = requete.donnees?.pagination;
  const filtresActifs = Boolean(q || categorie || marche || tri !== 'nom');

  return (
    <div className="space-y-6">
      <form
        role="search"
        onSubmit={(e) => e.preventDefault()}
        className="grid gap-4 rounded-2xl border border-encre-200/70 bg-white p-4 shadow-sm sm:grid-cols-2 sm:p-5 lg:grid-cols-[1.4fr_2fr_1fr_1fr]"
      >
        <Select
          libelle={T.marche}
          value={marche}
          onChange={(e) => modifier({ marche: e.target.value, page: 1 })}
          placeholder={T.tousMarches}
          options={marches.map((m) => ({ valeur: String(m.id), libelle: `${m.nom} (${m.ville})` }))}
        />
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
      ) : requete.chargement && !requete.donnees ? (
        <GrilleSquelettes />
      ) : stocks.length === 0 ? (
        <EmptyState titre={T.aucunResultat} description={T.aucunResultatAide} />
      ) : (
        <ul className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" aria-busy={requete.chargement || undefined}>
          {stocks.map((stock) => (
            <li key={stock.stock_id} className="flex">
              <CarteStock stock={stock} marches={parId} lienProduit={lienProduit} />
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
          <Button variante="secondaire" disabled={page >= pagination.derniere_page} onClick={() => modifier({ page: page + 1 })}>
            {TEXTES_UI.suivant}
            <ChevronRight aria-hidden="true" className="h-4 w-4" />
          </Button>
        </nav>
      ) : null}
    </div>
  );
}

/** Fiche produit : GET /stock/public/produits/{id}, tous les marchands qui le vendent. */
export function FicheProduitStocks({ produitId, lienRetour }) {
  const { parId } = useMarchesPublics();
  const requete = useRequete(`stock-public-produit-${produitId}`, (signal) => stockApi.produitPublic(produitId, {}, signal));
  const produit = requete.donnees?.produit;
  const stocks = requete.donnees?.stocks ?? [];

  return (
    <div className="space-y-6">
      <Link to={lienRetour} className="inline-flex items-center gap-1.5 text-sm font-semibold text-souk-700 hover:underline">
        <ArrowLeft aria-hidden="true" className="h-4 w-4" />
        {A.produit.retour}
      </Link>

      {requete.erreur ? (
        <Alerte action={<Button variante="secondaire" onClick={requete.recharger}>{TEXTES_UI.reessayer}</Button>}>
          {requete.erreur === 'Produit introuvable.' ? A.produit.introuvable : requete.erreur}
        </Alerte>
      ) : requete.chargement || !produit ? (
        <div className="grid gap-6 lg:grid-cols-[2fr_3fr]">
          <Skeleton className="aspect-[4/3] w-full rounded-2xl" />
          <div className="space-y-3">
            <Skeleton className="h-10 w-1/2" />
            <Skeleton className="h-24 w-full" />
          </div>
        </div>
      ) : (
        <>
          <section className="grid items-start gap-6 lg:grid-cols-[2fr_3fr]">
            <VignetteProduit nom={produit.nom} cle={produit.id} className="aspect-[4/3] rounded-2xl border border-encre-200/70 shadow-carte" />
            <div>
              {produit.categorie ? (
                <Badge ton={produit.categorie === 'fruit' ? 'accent' : 'succes'}>{LIBELLES_CATEGORIE[produit.categorie]}</Badge>
              ) : null}
              <h1 className="mt-3 font-display text-4xl font-semibold">{produit.nom}</h1>
              {stocks.length ? (
                <p className="mt-4 text-encre-600">
                  {A.produit.aPartirDe}{' '}
                  <span className="font-display text-2xl font-semibold tabular-nums text-souk-800">{formaterPrixKg(stocks[0].prix_vente_kg)}</span>
                </p>
              ) : null}
            </div>
          </section>

          <Card titre={A.produit.vendeurs} description={A.produit.vendeursDescription}>
            {stocks.length === 0 ? (
              <EmptyState compact titre={A.produit.aucunVendeur} />
            ) : (
              <ul className="divide-y divide-encre-100">
                {stocks.map((stock) => (
                  <li key={stock.stock_id} className="flex flex-wrap items-center justify-between gap-4 py-4">
                    <div className="min-w-0">
                      <p className="font-display text-xl font-semibold tabular-nums text-souk-800">{formaterPrixKg(stock.prix_vente_kg)}</p>
                      <Vendeur stock={stock} marches={parId} />
                      <p className="mt-0.5 text-xs text-encre-500">{A.disponible(formaterKg(stock.quantite_disponible_kg))}</p>
                    </div>
                    <BoutonAjouterPanier stock={stock} />
                  </li>
                ))}
              </ul>
            )}
          </Card>
        </>
      )}
    </div>
  );
}
