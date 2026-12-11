import type { Role } from '../types/auth';

/**
 * Chemin d'accueil de chaque rôle.
 * Centralisé ici pour que la navigation ne dépende pas du contexte React.
 */
export const ACCUEIL_PAR_ROLE: Record<Role, string> = {
  admin: '/admin',
  responsable: '/responsable',
  marchand: '/marchand',
  fournisseur: '/fournisseur',
};

export function accueilPourRole(role: Role): string {
  return ACCUEIL_PAR_ROLE[role];
}
