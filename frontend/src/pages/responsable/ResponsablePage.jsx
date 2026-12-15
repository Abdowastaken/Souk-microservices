import { Suspense, lazy, useState } from 'react';
import { useAuth } from '../../context/AuthContext';
import { Alerte, Chargement, Onglets } from '../../components/ui';
import { BoutiquesSection } from './BoutiquesSection';
const DashboardSection = lazy(() =>
  import('./DashboardSection').then((m) => ({ default: m.DashboardSection })),
);
import { LoyersSection } from './LoyersSection';
import { ReclamationsSection } from './ReclamationsSection';
import { ReglesSection } from './ReglesSection';
import { StrikesSection } from './StrikesSection';

const ONGLETS = [
  { cle: 'dashboard', libelle: 'Tableau de bord' },
  { cle: 'regles', libelle: 'Règles du marché' },
  { cle: 'boutiques', libelle: 'Boutiques' },
  { cle: 'loyers', libelle: 'Loyers' },
  { cle: 'litiges', libelle: 'Litiges' },
  { cle: 'strikes', libelle: 'Strikes & suspensions' },
];

export function ResponsablePage() {
  const { utilisateur } = useAuth();
  const [actif, setActif] = useState('dashboard');
  const marcheId = utilisateur?.marche_id ?? '';

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-3xl font-bold text-souk-900">
          Espace responsable de marché
        </h1>
        <p className="mt-1 text-sm text-encre-600">
          Règles, boutiques, loyers, arbitrage des litiges et suivi des strikes
          du marché{marcheId ? ` #${marcheId}` : ''}.
        </p>
      </div>

      {!marcheId ? (
        <Alerte>
          Votre compte n’est rattaché à aucun marché : contactez un
          administrateur.
        </Alerte>
      ) : (
        <>
          <Onglets onglets={ONGLETS} actif={actif} onChange={setActif} />

          {actif === 'dashboard' ? <Suspense fallback={<Chargement />}><DashboardSection marcheId={marcheId} /></Suspense> : null}
          {actif === 'regles' ? <ReglesSection marcheId={marcheId} /> : null}
          {actif === 'boutiques' ? (
            <BoutiquesSection marcheId={marcheId} />
          ) : null}
          {actif === 'loyers' ? <LoyersSection marcheId={marcheId} /> : null}
          {actif === 'litiges' ? <ReclamationsSection /> : null}
          {actif === 'strikes' ? <StrikesSection /> : null}
        </>
      )}
    </div>
  );
}
