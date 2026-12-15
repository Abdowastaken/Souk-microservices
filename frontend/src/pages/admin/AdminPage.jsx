import { Suspense, lazy, useState } from 'react';
import { Chargement, Onglets } from '../../components/ui';
import { AbonnementsSection } from './AbonnementsSection';
const DashboardSection = lazy(() =>
  import('./DashboardSection').then((m) => ({ default: m.DashboardSection })),
);
import { FournisseursSection } from './FournisseursSection';
import { MarchesSection } from './MarchesSection';
import { ResponsablesSection } from './ResponsablesSection';
import { UtilisateursSection } from './UtilisateursSection';

const ONGLETS = [
  { cle: 'dashboard', libelle: 'Tableau de bord' },
  { cle: 'marches', libelle: 'Marchés & abonnements' },
  { cle: 'responsables', libelle: 'Responsables' },
  { cle: 'fournisseurs', libelle: 'Fournisseurs' },
  { cle: 'utilisateurs', libelle: 'Utilisateurs' },
];

export function AdminPage() {
  const [actif, setActif] = useState('dashboard');

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-3xl font-bold text-souk-900">Espace administrateur</h1>
        <p className="mt-1 text-sm text-encre-600">
          Marchés, abonnements, responsables, validation fournisseurs et
          suspension des comptes.
        </p>
      </div>

      <Onglets onglets={ONGLETS} actif={actif} onChange={setActif} />

      {actif === 'dashboard' ? <Suspense fallback={<Chargement />}><DashboardSection /></Suspense> : null}
      {actif === 'marches' ? (
        <div className="space-y-5">
          <MarchesSection />
          <AbonnementsSection />
        </div>
      ) : null}
      {actif === 'responsables' ? <ResponsablesSection /> : null}
      {actif === 'fournisseurs' ? <FournisseursSection /> : null}
      {actif === 'utilisateurs' ? <UtilisateursSection /> : null}
    </div>
  );
}
