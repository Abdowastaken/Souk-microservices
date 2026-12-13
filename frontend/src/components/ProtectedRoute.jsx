import { Navigate, Outlet } from 'react-router-dom';
import { accueilPourRole } from '../config/acces';
import { useAuth } from '../context/AuthContext';
import { Chargement } from './ui';

/** Garde de route : authentification puis contrôle du rôle. */
export function RouteProtegee({ roles }) {
  const { utilisateur, chargement } = useAuth();

  if (chargement) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-souk-50">
        <Chargement message="Chargement de votre espace…" />
      </div>
    );
  }

  if (!utilisateur) {
    return <Navigate to="/login" replace />;
  }

  if (!roles.includes(utilisateur.role)) {
    return <Navigate to={accueilPourRole(utilisateur.role)} replace />;
  }

  return <Outlet />;
}
