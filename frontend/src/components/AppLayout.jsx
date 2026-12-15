import { Link, Outlet, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { LIBELLES_ROLE } from '../i18n/libelles';
import { Logo } from './Logo';
import { ProgressionDefilement } from './Reveal';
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

  const nomComplet = [utilisateur.prenom, utilisateur.nom].filter((v) => v).join(' ');
  const initiales = (nomComplet || 'S').split(' ').map((m) => m[0]).slice(0, 2).join('').toUpperCase();

  return (
    <div className="min-h-screen">
      <ProgressionDefilement />
      <header className="sticky top-0 z-30 border-b border-souk-900/10 bg-souk-800 text-white shadow-md">
        <div className="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
          <div className="flex items-center gap-3">
            <Link to="/"><Logo clair /></Link>
            <Badge ton="succes">{LIBELLES_ROLE[utilisateur.role]}</Badge>
          </div>

          <div className="flex items-center gap-3">
            <div className="hidden text-right text-sm leading-tight sm:block">
              <p className="font-semibold">{nomComplet}</p>
              <p className="text-xs text-souk-200">{utilisateur.telephone}</p>
            </div>
            <span className="flex h-9 w-9 items-center justify-center rounded-full bg-terre-400 text-sm font-bold text-souk-900">
              {initiales}
            </span>
            <button
              type="button"
              onClick={() => {
                deconnexion();
                navigate('/login', { replace: true });
              }}
              className="rounded-lg border border-white/25 px-3 py-1.5 text-sm font-semibold transition hover:bg-white/10"
            >
              Déconnexion
            </button>
          </div>
        </div>
      </header>

      <main className="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6">
        <Outlet />
      </main>
    </div>
  );
}
