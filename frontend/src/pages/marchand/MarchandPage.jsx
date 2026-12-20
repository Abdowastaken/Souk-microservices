import { EnTetePage } from '../../components/ui';
import { useSection } from '../../hooks/useSection';
import { TITRES_ESPACE } from '../../i18n/textes';
import { CaisseSection } from './CaisseSection';
import { CommandesClientsSection } from './CommandesClientsSection';
import { CommandesSection } from './CommandesSection';
import { DashboardSection } from './DashboardSection';
import { LoyersMarchandSection } from './LoyersSection';
import { OffresSection } from './OffresSection';
import { StocksSection } from './StocksSection';

export function MarchandPage() {
  const section = useSection('marchand');
  const [titre, description] = TITRES_ESPACE.marchand;

  return (
    <div className="space-y-6">
      <EnTetePage titre={titre} description={description} />

      {section === 'dashboard' ? <DashboardSection /> : null}
      {section === 'offres' ? <OffresSection /> : null}
      {section === 'commandes' ? <CommandesSection /> : null}
      {section === 'commandes-clients' ? <CommandesClientsSection /> : null}
      {section === 'caisse' ? <CaisseSection /> : null}
      {section === 'stocks' ? <StocksSection /> : null}
      {section === 'loyers' ? <LoyersMarchandSection /> : null}
    </div>
  );
}
