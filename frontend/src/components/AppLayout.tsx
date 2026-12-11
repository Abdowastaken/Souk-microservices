import { Link, Outlet, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { LIBELLES_ROLE } from '../i18n/libelles';
import { Badge } from './ui';

/**
 * Coquille commune aux espaces authentifiés : identité, rôle et déconnexion.
 * Aucune logique métier, uniquement la navigation.
 */
export function AppLayout() {
  const { utilisateur, deconnexion } = useAuth();
  const navigate = useNavigate();

  if (!utilisateur) {
    return null;
  }

  const nomComplet = [utilisateur.prenom, utilisateur.nom]
    .filter((valeur) => valeur)
    .join(' ');

  return (
    <div className="min-h-screen bg-souk-50">
      <header className="border-b border-encre-200 bg-white">
        <div className="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
          <div className="flex items-center gap-3">
            <Link
              to="/"
              className="text-lg font-semibold tracking-tight text-souk-800"
            >
              SOUK
            </Link>
            <Badge ton="succes">{LIBELLES_ROLE[utilisateur.role]}</Badge>
          </div>

          <div className="flex items-center gap-4">
            <div className="text-right text-sm leading-tight">
              <p className="font-medium text-encre-800">{nomComplet}</p>
              <p className="text-xs text-encre-500">{utilisateur.telephone}</p>
            </div>
            <button
              type="button"
              onClick={() => {
                deconnexion();
                navigate('/login', { replace: true });
              }}
              className="rounded-lg border border-encre-300 px-3 py-1.5 text-sm font-medium text-encre-700 transition hover:bg-encre-50"
            >
              Se déconnecter
            </button>
          </div>
        </div>
      </header>

      <main className="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6">
        <Outlet />
      </main>
    </div>
  );
}
