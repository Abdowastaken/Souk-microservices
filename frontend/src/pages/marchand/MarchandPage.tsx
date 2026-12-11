import { useState } from 'react';
import { Onglets, type Onglet } from '../../components/ui';
import { CaisseSection } from './CaisseSection';
import { CommandesSection } from './CommandesSection';
import { LoyersMarchandSection } from './LoyersSection';
import { OffresSection } from './OffresSection';
import { StocksSection } from './StocksSection';

const ONGLETS: Onglet[] = [
  { cle: 'offres', libelle: 'Catalogue' },
  { cle: 'commandes', libelle: 'Commandes' },
  { cle: 'caisse', libelle: 'Point de vente' },
  { cle: 'stocks', libelle: 'Stocks' },
  { cle: 'loyers', libelle: 'Loyers' },
];

export function MarchandPage() {
  const [actif, setActif] = useState('offres');

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-xl font-semibold text-encre-900">Espace marchand</h1>
        <p className="mt-1 text-sm text-encre-600">
          Commander auprès des fournisseurs, suivre les livraisons, encaisser
          au détail et piloter le stock de la boutique.
        </p>
      </div>

      <Onglets onglets={ONGLETS} actif={actif} onChange={setActif} />

      {actif === 'offres' ? <OffresSection /> : null}
      {actif === 'commandes' ? <CommandesSection /> : null}
      {actif === 'caisse' ? <CaisseSection /> : null}
      {actif === 'stocks' ? <StocksSection /> : null}
      {actif === 'loyers' ? <LoyersMarchandSection /> : null}
    </div>
  );
}
