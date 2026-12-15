/**
 * Classement par niveau de qualité, indépendamment du fournisseur.
 * Extra > Première > Deuxième ; à qualité égale, le prix au kilo le plus bas passe devant,
 * puis la plus grande quantité disponible.
 */
export const RANG_QUALITE = { extra: 3, premiere: 2, deuxieme: 1 };

export const NIVEAUX_QUALITE = [
  { cle: 'extra', etoiles: 3, resume: 'Sélection supérieure' },
  { cle: 'premiere', etoiles: 2, resume: 'Qualité marchande courante' },
  { cle: 'deuxieme', etoiles: 1, resume: 'Qualité économique' },
];

export function rangQualite(qualite) {
  return RANG_QUALITE[qualite] ?? 0;
}

const nombre = (v) => Number(v) || 0;

export const TRIS_OFFRES = [
  { cle: 'qualite', libelle: 'Qualité (du meilleur au moins bon)' },
  { cle: 'prix_asc', libelle: 'Prix croissant' },
  { cle: 'prix_desc', libelle: 'Prix décroissant' },
  { cle: 'dispo', libelle: 'Quantité disponible' },
];

export function trierOffres(offres, tri = 'qualite') {
  const copie = [...offres];

  copie.sort((a, b) => {
    if (tri === 'prix_asc') {
      return nombre(a.prix_kg) - nombre(b.prix_kg);
    }
    if (tri === 'prix_desc') {
      return nombre(b.prix_kg) - nombre(a.prix_kg);
    }
    if (tri === 'dispo') {
      return nombre(b.quantite_disponible_kg) - nombre(a.quantite_disponible_kg);
    }

    return (
      rangQualite(b.qualite) - rangQualite(a.qualite) ||
      nombre(a.prix_kg) - nombre(b.prix_kg) ||
      nombre(b.quantite_disponible_kg) - nombre(a.quantite_disponible_kg)
    );
  });

  return copie;
}

export function repartitionQualite(offres) {
  return NIVEAUX_QUALITE.map((niveau) => ({
    ...niveau,
    total: offres.filter((o) => o.qualite === niveau.cle).length,
  }));
}
