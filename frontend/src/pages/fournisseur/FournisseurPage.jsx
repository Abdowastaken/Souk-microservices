import { Suspense, lazy, useState } from 'react';
import { useAuth } from '../../context/AuthContext';
import { LIBELLES_VALIDATION } from '../../i18n/libelles';
import { Alerte, Chargement, Onglets } from '../../components/ui';
import { CommandesSection } from './CommandesSection';
const DashboardSection = lazy(() =>
  import('./DashboardSection').then((m) => ({ default: m.DashboardSection })),
);
import { OffresSection } from './OffresSection';
import { ReclamationsSection } from './ReclamationsSection';
import { StrikesSection } from './StrikesSection';

const ONGLETS = [
  { cle: 'dashboard', libelle: 'Tableau de bord' },
  { cle: 'offres', libelle: 'Mes offres' },
  { cle: 'commandes', libelle: 'Commandes' },
  { cle: 'litiges', libelle: 'Réclamations' },
  { cle: 'strikes', libelle: 'Strikes' },
];

export function FournisseurPage() {
  const { utilisateur } = useAuth();
  const [actif, setActif] = useState('dashboard');
  const fournisseur = utilisateur?.fournisseur ?? null;

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-3xl font-bold text-souk-900">
          Espace fournisseur
        </h1>
        <p className="mt-1 text-sm text-encre-600">
          Publiez vos offres, suivez les commandes, répondez aux réclamations et
          surveillez vos strikes par marché.
        </p>
      </div>

      {utilisateur?.statut === 'suspendu' ? (
        <Alerte ton="danger">
          Votre compte est suspendu : contactez un administrateur.
        </Alerte>
      ) : null}

      {fournisseur && fournisseur.statut_validation !== 'valide' ? (
        <Alerte
          ton={fournisseur.statut_validation === 'refuse' ? 'danger' : 'alerte'}
        >
          Dossier fournisseur{' '}
          {LIBELLES_VALIDATION[fournisseur.statut_validation].toLowerCase()}.
          {fournisseur.statut_validation === 'en_attente'
            ? ' La publication des offres sera possible après validation.'
            : fournisseur.motif_refus
              ? ` Motif du refus : ${fournisseur.motif_refus}`
              : ''}
        </Alerte>
      ) : null}

      <Onglets onglets={ONGLETS} actif={actif} onChange={setActif} />

      {actif === 'dashboard' ? <Suspense fallback={<Chargement />}><DashboardSection /></Suspense> : null}
      {actif === 'offres' ? <OffresSection /> : null}
      {actif === 'commandes' ? <CommandesSection /> : null}
      {actif === 'litiges' ? <ReclamationsSection /> : null}
      {actif === 'strikes' ? <StrikesSection /> : null}
    </div>
  );
}
