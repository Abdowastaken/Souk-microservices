import { useEffect, useState } from 'react';
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom';
import { ChevronRight, LogOut, Menu, X } from 'lucide-react';
import { EVENEMENT_COMMANDES_CLIENT, commandesClientApi } from '../api/commandesClientApi';
import { useAuth } from '../context/AuthContext';
import { usePanier } from '../context/PanierContext';
import { accueilPourRole, cheminSection } from '../config/acces';
import { ICONE_CATALOGUE, sectionActive, sectionsDuRole } from '../config/navigation';
import { LIBELLES_ROLE } from '../i18n/libelles';
import { TEXTES_LAYOUT, TITRES_ESPACE } from '../i18n/textes';
import { Logo } from './Logo';
import { AlertesTempsReel } from './notifications/AlertesTempsReel';
import { CentreNotifications } from './notifications/CentreNotifications';
import { useTempsReel } from '../realtime/TempsReelContext';

function initialesDe(utilisateur) {
  const nom = [utilisateur.prenom, utilisateur.nom].filter(Boolean).join(' ') || 'Souk';

  return nom.split(' ').map((mot) => mot[0]).slice(0, 2).join('').toUpperCase();
}

const INTERVALLE_COMPTEURS_MS = 60_000;

/**
 * Pastilles de la barre latérale, lues dans l'API : articles du panier
 * (client) et commandes en attente d'une décision de stock (marchand).
 * Un compteur qui ne se charge pas n'affiche simplement rien.
 */
function useCompteurs(role) {
  const { nombreArticles } = usePanier();
  const [decisions, setDecisions] = useState(0);

  useEffect(() => {
    if (role !== 'marchand') {
      return undefined;
    }

    let actif = true;
    const lire = () =>
      commandesClientApi
        .listerRecues({ decision_stock: 'en_attente', par_page: 1 })
        .then((donnees) => actif && setDecisions(donnees.pagination?.total ?? 0))
        .catch(() => {});

    void lire();
    const minuteur = window.setInterval(lire, INTERVALLE_COMPTEURS_MS);
    window.addEventListener(EVENEMENT_COMMANDES_CLIENT, lire);

    return () => {
      actif = false;
      window.clearInterval(minuteur);
      window.removeEventListener(EVENEMENT_COMMANDES_CLIENT, lire);
    };
  }, [role]);

  return {
    panier: role === 'client' ? { valeur: nombreArticles, libelle: TEXTES_LAYOUT.articlesPanier(nombreArticles) } : null,
    'commandes-clients': role === 'marchand' ? { valeur: decisions, libelle: TEXTES_LAYOUT.decisionsStock(decisions) } : null,
  };
}

function NavigationRole({ role, sectionCourante, onNaviguer }) {
  const sections = sectionsDuRole(role);
  const compteurs = useCompteurs(role);

  return (
    <nav aria-label={TEXTES_LAYOUT.navigationPrincipale} className="flex flex-1 flex-col gap-1">
      {sections.map((section, index) => {
        const Icone = section.icone;
        const active = section.cle === sectionCourante;

        return (
          <NavLink
            key={section.cle}
            to={cheminSection(role, index === 0 ? null : section.cle)}
            end
            onClick={onNaviguer}
            aria-current={active ? 'page' : undefined}
            className={`group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition ${
              active ? 'bg-white/15 text-white shadow-sm' : 'text-souk-100 hover:bg-white/10 hover:text-white'
            }`}
          >
            <Icone aria-hidden="true" className={`h-[18px] w-[18px] ${active ? 'text-agrume-300' : 'text-souk-200 group-hover:text-white'}`} />
            {section.libelle}
            {compteurs[section.cle]?.valeur > 0 ? (
              <span className="ml-auto inline-flex min-w-6 items-center justify-center rounded-full bg-agrume-500 px-1.5 text-xs font-bold text-encre-900">
                <span aria-hidden="true">{compteurs[section.cle].valeur}</span>
                <span className="sr-only">{compteurs[section.cle].libelle}</span>
              </span>
            ) : null}
          </NavLink>
        );
      })}

      <div className="mt-auto border-t border-white/10 pt-3">
        <Link
          to="/catalogue"
          onClick={onNaviguer}
          className="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-souk-100 transition hover:bg-white/10 hover:text-white"
        >
          <ICONE_CATALOGUE aria-hidden="true" className="h-[18px] w-[18px] text-souk-200" />
          {TEXTES_LAYOUT.catalogue}
        </Link>
      </div>
    </nav>
  );
}

function PanneauLateral({ role, sectionCourante, onNaviguer }) {
  return (
    <div className="motif-zellige-clair flex h-full flex-col gap-6 bg-souk-900 px-4 py-5">
      <Link to={accueilPourRole(role)} onClick={onNaviguer} className="px-2">
        <Logo clair />
      </Link>
      <NavigationRole role={role} sectionCourante={sectionCourante} onNaviguer={onNaviguer} />
    </div>
  );
}

/**
 * Coquille des espaces authentifiés : barre latérale par rôle (tiroir sur
 * mobile), barre supérieure avec fil d'Ariane et profil. Aucune logique métier.
 */
export function AppLayout() {
  const { utilisateur, deconnexion } = useAuth();
  const navigate = useNavigate();
  const { pathname } = useLocation();
  const [tiroirOuvert, setTiroirOuvert] = useState(false);
  const { actif: tempsReel } = useTempsReel();

  useEffect(() => {
    if (!tiroirOuvert) {
      return undefined;
    }

    const touche = (evenement) => {
      if (evenement.key === 'Escape') {
        setTiroirOuvert(false);
      }
    };
    document.addEventListener('keydown', touche);

    return () => document.removeEventListener('keydown', touche);
  }, [tiroirOuvert]);

  if (!utilisateur) {
    return null;
  }

  const role = utilisateur.role;
  const segment = pathname.split('/').filter(Boolean)[1];
  const section = sectionActive(role, segment);
  const [titreEspace] = TITRES_ESPACE[role] ?? [LIBELLES_ROLE[role]];
  const nomComplet = [utilisateur.prenom, utilisateur.nom].filter(Boolean).join(' ');
  const fermerTiroir = () => setTiroirOuvert(false);

  return (
    <div className="min-h-screen lg:pl-64">
      <a
        href="#contenu"
        className="sr-only z-[60] rounded-lg bg-white px-4 py-2 font-semibold text-souk-800 focus:not-sr-only focus:fixed focus:left-4 focus:top-4"
      >
        {TEXTES_LAYOUT.allerAuContenu}
      </a>

      <aside className="fixed inset-y-0 left-0 z-40 hidden w-64 lg:block">
        <PanneauLateral role={role} sectionCourante={section?.cle} />
      </aside>

      {tiroirOuvert ? (
        <div className="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label={TEXTES_LAYOUT.navigationPrincipale}>
          <div aria-hidden="true" onClick={fermerTiroir} className="absolute inset-0 animate-fondu bg-encre-900/50" />
          <div className="relative h-full w-72 max-w-[85vw] animate-tiroir shadow-flottante">
            <button
              type="button"
              onClick={fermerTiroir}
              aria-label={TEXTES_LAYOUT.fermerMenu}
              className="absolute right-3 top-4 z-10 rounded-lg p-2 text-white hover:bg-white/10"
            >
              <X aria-hidden="true" className="h-5 w-5" />
            </button>
            <PanneauLateral role={role} sectionCourante={section?.cle} onNaviguer={fermerTiroir} />
          </div>
        </div>
      ) : null}

      <header className="sticky top-0 z-30 border-b border-encre-200/70 bg-creme/90 backdrop-blur">
        <div className="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3 sm:px-6 lg:px-8">
          <button
            type="button"
            onClick={() => setTiroirOuvert(true)}
            aria-label={TEXTES_LAYOUT.ouvrirMenu}
            aria-expanded={tiroirOuvert}
            className="rounded-lg p-2 text-encre-700 hover:bg-encre-100 lg:hidden"
          >
            <Menu aria-hidden="true" className="h-5 w-5" />
          </button>

          <nav aria-label={TEXTES_LAYOUT.filAriane} className="min-w-0 flex-1">
            <ol className="flex min-w-0 items-center gap-1.5 text-sm">
              <li className="hidden sm:block">
                <Link to={accueilPourRole(role)} className="font-medium text-encre-600 hover:text-souk-700">
                  {titreEspace}
                </Link>
              </li>
              <li aria-hidden="true" className="hidden text-encre-400 sm:block">
                <ChevronRight className="h-4 w-4" />
              </li>
              <li className="truncate font-semibold text-encre-900" aria-current="page">
                {section?.libelle}
              </li>
            </ol>
          </nav>

          <div className="flex items-center gap-2 sm:gap-3">
            {tempsReel ? <CentreNotifications /> : null}
            <div className="hidden text-right leading-tight sm:block">
              <p className="text-sm font-semibold text-encre-900">{nomComplet}</p>
              <p className="text-xs text-encre-600">{LIBELLES_ROLE[role]}</p>
            </div>
            <span
              aria-hidden="true"
              className="flex h-10 w-10 items-center justify-center rounded-full bg-agrume-500 text-sm font-bold text-encre-900 ring-2 ring-white"
            >
              {initialesDe(utilisateur)}
            </span>
            <button
              type="button"
              onClick={() => {
                deconnexion();
                navigate('/login', { replace: true });
              }}
              className="inline-flex items-center gap-2 rounded-xl border border-encre-200 bg-white px-3 py-2 text-sm font-semibold text-encre-700 transition hover:bg-encre-50"
            >
              <LogOut aria-hidden="true" className="h-4 w-4" />
              <span className="hidden sm:inline">{TEXTES_LAYOUT.deconnexion}</span>
              <span className="sr-only sm:hidden">{TEXTES_LAYOUT.deconnexion}</span>
            </button>
          </div>
        </div>
      </header>

      <main id="contenu" tabIndex={-1} className="mx-auto w-full max-w-7xl px-4 py-6 outline-none sm:px-6 sm:py-8 lg:px-8">
        <Outlet />
      </main>

      {tempsReel ? <AlertesTempsReel /> : null}
    </div>
  );
}
