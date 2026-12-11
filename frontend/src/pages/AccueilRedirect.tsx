import { Navigate } from 'react-router-dom';
import { Chargement } from '../components/ui';
import { accueilPourRole } from '../config/acces';
import { useAuth } from '../context/AuthContext';

/**
 * Entrée de l'application : redirige vers l'espace correspondant au rôle.
 * Aucune donnée métier n'est chargée ici.
 */
export function AccueilRedirect() {
  const { utilisateur, chargement } = useAuth();

  if (chargement) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-souk-50">
        <Chargement message="Ouverture de SOUK…" />
      </div>
    );
  }

  return (
    <Navigate
      to={utilisateur ? accueilPourRole(utilisateur.role) : '/login'}
      replace
    />
  );
}
