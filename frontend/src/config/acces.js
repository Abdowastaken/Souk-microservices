/**
 * Chemin d'accueil de chaque rôle.
 * Centralisé ici pour que la navigation ne dépende pas du contexte React.
 */
export const ACCUEIL_PAR_ROLE = {
  admin: '/admin',
  responsable: '/responsable',
  marchand: '/marchand',
  fournisseur: '/fournisseur',
  client: '/client',
  livreur: '/livreur',
};

/** Rôles disposant d'un espace authentifié (tous ceux du service auth-users). */
export const ROLES_AVEC_ESPACE = Object.keys(ACCUEIL_PAR_ROLE);

/** Rôles ouverts à l'inscription libre (InscriptionRequest : role in:…). */
export const ROLES_INSCRIPTION = ['marchand', 'fournisseur', 'client', 'livreur'];

export function accueilPourRole(role) {
  return ACCUEIL_PAR_ROLE[role] ?? '/';
}

export function cheminSection(role, section) {
  const accueil = accueilPourRole(role);

  return section ? `${accueil}/${section}` : accueil;
}
