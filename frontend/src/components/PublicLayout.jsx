import { Link, NavLink } from 'react-router-dom';
import { ShoppingCart } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { usePanier } from '../context/PanierContext';
import { accueilPourRole } from '../config/acces';
import { TEXTES_LAYOUT, TEXTES_PUBLIC } from '../i18n/textes';
import { classesBoutonPrimaire } from '../styles/ui';
import { Logo } from './Logo';

const T = TEXTES_PUBLIC;

/** En-tête des pages publiques (landing, catalogue) : liens et accès au compte. */
export function EnTetePublic({ ancres = false }) {
  const { utilisateur } = useAuth();
  const { estClient, nombreArticles } = usePanier();
  const lien = 'rounded-lg px-1 py-1 text-sm font-semibold text-encre-700 transition hover:text-souk-700';

  return (
    <div className="sticky top-0 z-40 border-b border-encre-200/60 bg-creme/90 backdrop-blur">
      <a href="#contenu" className="sr-only z-[60] rounded-lg bg-white px-4 py-2 font-semibold focus:not-sr-only focus:fixed focus:left-4 focus:top-4">
        {TEXTES_LAYOUT.allerAuContenu}
      </a>
      <header className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3.5 sm:px-6 lg:px-8">
        <Link to="/" aria-label="Souk — accueil"><Logo /></Link>
        <nav aria-label={TEXTES_LAYOUT.navigationPrincipale} className="hidden items-center gap-7 md:flex">
          <NavLink to="/catalogue" className={({ isActive }) => `${lien} ${isActive ? 'text-souk-700' : ''}`}>{T.nav.catalogue}</NavLink>
          {ancres ? (
            <>
              <a href="#fonctionnement" className={lien}>{T.nav.fonctionnement}</a>
              <a href="#espaces" className={lien}>{T.nav.espaces}</a>
            </>
          ) : null}
        </nav>
        <div className="flex items-center gap-2">
          {estClient ? (
            <Link
              to="/client/panier"
              className="relative rounded-lg p-2 text-encre-700 transition hover:bg-souk-50 hover:text-souk-800"
              aria-label={`${TEXTES_LAYOUT.panier} : ${TEXTES_LAYOUT.articlesPanier(nombreArticles)}`}
            >
              <ShoppingCart aria-hidden="true" className="h-5 w-5" />
              {nombreArticles > 0 ? (
                <span aria-hidden="true" className="absolute -right-0.5 -top-0.5 inline-flex min-w-5 items-center justify-center rounded-full bg-agrume-500 px-1 text-[11px] font-bold text-encre-900">
                  {nombreArticles}
                </span>
              ) : null}
            </Link>
          ) : null}
          {utilisateur ? (
            <Link to={accueilPourRole(utilisateur.role)} className={classesBoutonPrimaire}>{T.monEspace}</Link>
          ) : (
            <>
              <Link to="/login" className="rounded-lg px-3 py-2 text-sm font-semibold text-souk-800 hover:bg-souk-50">{T.connexion}</Link>
              <Link to="/register" className={`${classesBoutonPrimaire} hidden sm:inline-flex`}>{T.inscription}</Link>
            </>
          )}
        </div>
      </header>
      <nav aria-label={T.nav.catalogue} className="flex justify-center gap-6 border-t border-encre-200/60 py-2 md:hidden">
        <NavLink to="/catalogue" className={lien}>{T.nav.catalogue}</NavLink>
        {!utilisateur ? <Link to="/register" className={lien}>{T.inscription}</Link> : null}
      </nav>
    </div>
  );
}

export function PiedDePage() {
  return (
    <footer className="motif-zellige-clair mt-20 bg-souk-900 text-souk-100">
      <div className="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-10 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
        <div>
          <Logo clair />
          <p className="mt-2 max-w-md text-sm text-souk-100">{T.pied}</p>
        </div>
        <nav aria-label={T.piedLiens} className="flex flex-wrap gap-5 text-sm font-semibold">
          <Link to="/catalogue" className="hover:text-white hover:underline">{T.nav.catalogue}</Link>
          <Link to="/login" className="hover:text-white hover:underline">{T.connexion}</Link>
          <Link to="/register" className="hover:text-white hover:underline">{T.inscription}</Link>
        </nav>
      </div>
    </footer>
  );
}
