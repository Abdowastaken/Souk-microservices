import { useMemo } from 'react';
import { commandesApi } from '../../api/commandesApi';
import { useAuth } from '../../context/AuthContext';
import { useRequete } from '../../hooks/useRequete';
import type { EtatStrikes } from '../../types/commandes';
import { LIBELLES_VALIDATION } from '../../i18n/libelles';
import { Alerte, Badge, Carte, Chargement, EtatVide } from '../../components/ui';
import {
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

export function StrikesSection() {
  const { utilisateur } = useAuth();
  const fournisseur = utilisateur?.fournisseur ?? null;
  const valide = fournisseur?.statut_validation === 'valide';

  const commandes = useRequete('commandes-fournisseur-strikes', () =>
    valide ? commandesApi.listerCommandes() : Promise.resolve([]),
  );

  const marches = useMemo(() => {
    const comptes = new Map<string, number>();

    for (const commande of commandes.donnees ?? []) {
      comptes.set(commande.marche_id, (comptes.get(commande.marche_id) ?? 0) + 1);
    }

    return [...comptes.entries()].sort((a, b) => b[1] - a[1]);
  }, [commandes.donnees]);

  const cleMarches = marches.map(([marcheId]) => marcheId).join(',');

  const etats = useRequete<EtatStrikes[]>(
    `strikes-fournisseur-${fournisseur?.id ?? ''}-${cleMarches}`,
    async () => {
      if (!fournisseur || !valide || !cleMarches) {
        return [];
      }

      return Promise.all(
        marches.map(([marcheId]) =>
          commandesApi.etatStrikes(fournisseur.id, marcheId),
        ),
      );
    },
  );

  if (!fournisseur) {
    return (
      <Alerte ton="danger">
        Aucun profil fournisseur n’est associé à ce compte.
      </Alerte>
    );
  }

  if (!valide) {
    return (
      <Alerte ton={fournisseur.statut_validation === 'refuse' ? 'danger' : 'alerte'}>
        Dossier fournisseur {LIBELLES_VALIDATION[fournisseur.statut_validation].toLowerCase()} :
        le suivi des strikes sera disponible après validation.
      </Alerte>
    );
  }

  const parMarche = new Map(
    (etats.donnees ?? []).map((etat) => [etat.marche_id, etat]),
  );

  return (
    <Carte
      titre="Mes strikes par marché"
      description="Seuls les strikes actifs non expirés sont comptés. L’alerte et la suspension dépendent des règles de chaque marché."
    >
      {commandes.erreur ? <Alerte>{commandes.erreur}</Alerte> : null}
      {etats.erreur ? <Alerte>{etats.erreur}</Alerte> : null}
      {commandes.chargement || etats.chargement ? <Chargement /> : null}

      {!commandes.chargement && marches.length === 0 ? (
        <EtatVide>
          Aucune commande sur un marché : aucun strike à afficher.
        </EtatVide>
      ) : null}

      {marches.length > 0 ? (
        <div className="overflow-x-auto">
          <table className={classesTableau}>
            <thead>
              <tr>
                <th className={classesTh}>Marché</th>
                <th className={classesTh}>Commandes</th>
                <th className={classesTh}>Strikes actifs</th>
                <th className={classesTh}>Seuil alerte</th>
                <th className={classesTh}>Seuil suspension</th>
                <th className={classesTh}>État</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-encre-100">
              {marches.map(([marcheId, nombreCommandes]) => {
                const etat = parMarche.get(marcheId);

                return (
                  <tr key={marcheId}>
                    <td className={classesTd}>
                      <span className="font-medium text-encre-900">
                        Marché #{marcheId}
                      </span>
                    </td>
                    <td className={classesTd}>{nombreCommandes}</td>
                    <td className={classesTd}>
                      <span
                        className={
                          etat?.alerte
                            ? 'font-semibold text-red-600'
                            : 'text-encre-700'
                        }
                      >
                        {etat?.strikes_actifs ?? '—'}
                      </span>
                    </td>
                    <td className={classesTd}>{etat?.seuil_alerte_strikes ?? '—'}</td>
                    <td className={classesTd}>
                      {etat?.seuil_suspension_strikes ?? '—'}
                    </td>
                    <td className={classesTd}>
                      {etat?.suspension_en_cours ? (
                        <Badge ton="danger">Suspendu sur ce marché</Badge>
                      ) : etat?.alerte ? (
                        <Badge ton="alerte">
                          Alerte : {etat.strikes_actifs} strike(s)
                        </Badge>
                      ) : (
                        <Badge ton="succes">Sous contrôle</Badge>
                      )}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      ) : null}
    </Carte>
  );
}
