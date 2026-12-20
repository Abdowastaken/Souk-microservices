import { useAuth } from '../../context/AuthContext';
import { useSection } from '../../hooks/useSection';
import { LIBELLES_VALIDATION } from '../../i18n/libelles';
import { TITRES_ESPACE } from '../../i18n/textes';
import { Alerte, EnTetePage } from '../../components/ui';
import { CommandesSection } from './CommandesSection';
import { DashboardSection } from './DashboardSection';
import { OffresSection } from './OffresSection';
import { ReclamationsSection } from './ReclamationsSection';
import { StrikesSection } from './StrikesSection';

export function FournisseurPage() {
  const { utilisateur } = useAuth();
  const actif = useSection('fournisseur');
  const [titre, description] = TITRES_ESPACE.fournisseur;
  const fournisseur = utilisateur?.fournisseur ?? null;

  return (
    <div className="space-y-6">
      <EnTetePage titre={titre} description={description} />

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

      {actif === 'dashboard' ? <DashboardSection /> : null}
      {actif === 'offres' ? <OffresSection /> : null}
      {actif === 'commandes' ? <CommandesSection /> : null}
      {actif === 'litiges' ? <ReclamationsSection /> : null}
      {actif === 'strikes' ? <StrikesSection /> : null}
    </div>
  );
}
