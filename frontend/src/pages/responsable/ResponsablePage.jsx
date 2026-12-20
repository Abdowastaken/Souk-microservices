import { useAuth } from '../../context/AuthContext';
import { Alerte, EnTetePage } from '../../components/ui';
import { useSection } from '../../hooks/useSection';
import { TITRES_ESPACE } from '../../i18n/textes';
import { LivreursSection } from '../commun/LivreursSection';
import { BoutiquesSection } from './BoutiquesSection';
import { DashboardSection } from './DashboardSection';
import { LoyersSection } from './LoyersSection';
import { ReclamationsSection } from './ReclamationsSection';
import { ReglesSection } from './ReglesSection';
import { StrikesSection } from './StrikesSection';

export function ResponsablePage() {
  const { utilisateur } = useAuth();
  const section = useSection('responsable');
  const marcheId = utilisateur?.marche_id ?? '';
  const [titre, description] = TITRES_ESPACE.responsable;

  return (
    <div className="space-y-6">
      <EnTetePage titre={titre} description={description} />

      {!marcheId ? (
        <Alerte>Votre compte n’est rattaché à aucun marché : contactez un administrateur.</Alerte>
      ) : (
        <>
          {section === 'dashboard' ? <DashboardSection marcheId={marcheId} /> : null}
          {section === 'regles' ? <ReglesSection marcheId={marcheId} /> : null}
          {section === 'boutiques' ? <BoutiquesSection marcheId={marcheId} /> : null}
          {section === 'loyers' ? <LoyersSection marcheId={marcheId} /> : null}
          {section === 'litiges' ? <ReclamationsSection /> : null}
          {section === 'strikes' ? <StrikesSection /> : null}
          {section === 'livreurs' ? <LivreursSection /> : null}
        </>
      )}
    </div>
  );
}
