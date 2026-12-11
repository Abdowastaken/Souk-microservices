import { useState } from 'react';
import { Onglets, type Onglet } from '../../components/ui';
import { AbonnementsSection } from './AbonnementsSection';
import { FournisseursSection } from './FournisseursSection';
import { MarchesSection } from './MarchesSection';
import { ResponsablesSection } from './ResponsablesSection';
import { UtilisateursSection } from './UtilisateursSection';

const ONGLETS: Onglet[] = [
  { cle: 'marches', libelle: 'Marchés & abonnements' },
  { cle: 'responsables', libelle: 'Responsables' },
  { cle: 'fournisseurs', libelle: 'Fournisseurs' },
  { cle: 'utilisateurs', libelle: 'Utilisateurs' },
];

export function AdminPage() {
  const [actif, setActif] = useState('marches');

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-xl font-semibold text-encre-900">Espace administrateur</h1>
        <p className="mt-1 text-sm text-encre-600">
          Marchés, abonnements, responsables, validation fournisseurs et
          suspension des comptes.
        </p>
      </div>

      <Onglets onglets={ONGLETS} actif={actif} onChange={setActif} />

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
