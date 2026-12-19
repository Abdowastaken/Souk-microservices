import { NavLink } from 'react-router-dom';
import { usePanier } from '../../context/PanierContext';

const LIENS = [
  { vers: '/client/panier', libelle: 'Mon panier', avecCompteur: true },
  { vers: '/client/commandes', libelle: 'Mes commandes' },
];

/**
 * Navigation de l'espace client : panier (avec compteur) et historique.
 * Affichée en tête des écrans panier / commande / historique.
 */
export function BarreClient() {
  const { nombreArticles } = usePanier();

  return (
    <nav
      aria-label="Espace client"
      className="flex flex-wrap items-center gap-1.5 rounded-xl border border-encre-200/80 bg-white/80 p-1.5 shadow-sm"
    >
      <NavLink
        to="/client"
        end
        className="rounded-lg px-3.5 py-2 text-sm font-semibold text-encre-600 transition hover:bg-souk-50 hover:text-souk-800"
      >
        Catalogue
      </NavLink>
      {LIENS.map((lien) => (
        <NavLink
          key={lien.vers}
          to={lien.vers}
          className={({ isActive }) =>
            `rounded-lg px-3.5 py-2 text-sm font-semibold transition ${
              isActive
                ? 'bg-souk-700 text-white shadow-sm'
                : 'text-encre-600 hover:bg-souk-50 hover:text-souk-800'
            }`
          }
        >
          {lien.libelle}
          {lien.avecCompteur && nombreArticles > 0 ? (
            <span className="ml-2 inline-flex min-w-5 items-center justify-center rounded-full bg-terre-400 px-1.5 text-xs font-bold text-souk-900">
              {nombreArticles}
            </span>
          ) : null}
        </NavLink>
      ))}
    </nav>
  );
}
