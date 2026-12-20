import { EnTetePage } from '../../components/ui';
import { useSection } from '../../hooks/useSection';
import { TITRES_ESPACE } from '../../i18n/textes';
import { LivreursSection } from '../commun/LivreursSection';
import { AbonnementsSection } from './AbonnementsSection';
import { DashboardSection } from './DashboardSection';
import { FournisseursSection } from './FournisseursSection';
import { MarchesSection } from './MarchesSection';
import { ResponsablesSection } from './ResponsablesSection';
import { UtilisateursSection } from './UtilisateursSection';

export function AdminPage() {
  const section = useSection('admin');
  const [titre, description] = TITRES_ESPACE.admin;

  return (
    <div className="space-y-6">
      <EnTetePage titre={titre} description={description} />

      {section === 'dashboard' ? <DashboardSection /> : null}
      {section === 'marches' ? (
        <div className="space-y-6">
          <MarchesSection />
          <AbonnementsSection />
        </div>
      ) : null}
      {section === 'responsables' ? <ResponsablesSection /> : null}
      {section === 'fournisseurs' ? <FournisseursSection /> : null}
      {section === 'livreurs' ? <LivreursSection /> : null}
      {section === 'utilisateurs' ? <UtilisateursSection /> : null}
    </div>
  );
}
