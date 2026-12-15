import { Suspense, lazy, useState } from 'react';
import { Chargement, Onglets } from '../../components/ui';
import { CaisseSection } from './CaisseSection';
import { CommandesSection } from './CommandesSection';
const DashboardSection = lazy(() =>
  import('./DashboardSection').then((m) => ({ default: m.DashboardSection })),
);
import { LoyersMarchandSection } from './LoyersSection';
import { OffresSection } from './OffresSection';
import { StocksSection } from './StocksSection';

const ONGLETS = [
  { cle: 'dashboard', libelle: 'Tableau de bord' },
  { cle: 'offres', libelle: 'Catalogue' },
  { cle: 'commandes', libelle: 'Commandes' },
  { cle: 'caisse', libelle: 'Point de vente' },
  { cle: 'stocks', libelle: 'Stocks' },
  { cle: 'loyers', libelle: 'Loyers' },
];

export function MarchandPage() {
  const [actif, setActif] = useState('dashboard');

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-3xl font-bold text-souk-900">Espace marchand</h1>
        <p className="mt-1 text-sm text-encre-600">
          Commander auprès des fournisseurs, suivre les livraisons, encaisser
          au détail et piloter le stock de la boutique.
        </p>
      </div>

      <Onglets onglets={ONGLETS} actif={actif} onChange={setActif} />

      {actif === 'dashboard' ? <DashboardSection onOuvrirCatalogue={() => setActif('offres')} /> : null}
      {actif === 'offres' ? <OffresSection /> : null}
      {actif === 'commandes' ? <CommandesSection /> : null}
      {actif === 'caisse' ? <CaisseSection /> : null}
      {actif === 'stocks' ? <StocksSection /> : null}
      {actif === 'loyers' ? <LoyersMarchandSection /> : null}
    </div>
  );
}
