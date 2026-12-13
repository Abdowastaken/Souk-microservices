import { useState } from 'react';
import { authApi } from '../../api/authApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import { useAuth } from '../../context/AuthContext';
import type { Role, StatutUtilisateur } from '../../types/auth';
import { LIBELLES_ROLE, formaterDateHeure } from '../../i18n/libelles';
import { Alerte, Badge, Carte, Chargement, EtatVide } from '../../components/ui';
import {
  classesBoutonDanger,
  classesBoutonSecondaire,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

export function UtilisateursSection() {
  const { utilisateur: compteConnecte } = useAuth();
  const [role, setRole] = useState<Role | ''>('');
  const [statut, setStatut] = useState<StatutUtilisateur | ''>('');
  const [message, setMessage] = useState<string | null>(null);

  const { donnees, chargement, erreur, recharger } = useRequete(
    `utilisateurs-${role}-${statut}`,
    () => authApi.listerUtilisateurs({ role, statut }),
  );

  const changerStatut = useAction((id: string, action: 'suspendre' | 'reactiver') =>
    action === 'suspendre'
      ? authApi.suspendreUtilisateur(id)
      : authApi.reactiverUtilisateur(id),
  );

  async function basculer(id: string, cible: StatutUtilisateur) {
    setMessage(null);
    const resultat = await changerStatut.executer(
      id,
      cible === 'suspendu' ? 'suspendre' : 'reactiver',
    );

    if (resultat) {
      setMessage(cible === 'suspendu' ? 'Compte suspendu.' : 'Compte réactivé.');
      recharger();
    }
  }

  const utilisateurs = donnees ?? [];

  return (
    <Carte
      titre="Utilisateurs"
      description="Suspension globale d'un compte : un fournisseur suspendu est bloqué dans tout le catalogue."
      actions={
        <div className="flex flex-wrap gap-2">
          <select
            value={role}
            onChange={(evenement) => setRole(evenement.target.value as Role | '')}
            className="rounded-lg border border-encre-300 bg-white px-3 py-2 text-sm"
          >
            <option value="">Tous les rôles</option>
            <option value="admin">Administrateur</option>
            <option value="responsable">Responsable</option>
            <option value="marchand">Marchand</option>
            <option value="fournisseur">Fournisseur</option>
          </select>
          <select
            value={statut}
            onChange={(evenement) =>
              setStatut(evenement.target.value as StatutUtilisateur | '')
            }
            className="rounded-lg border border-encre-300 bg-white px-3 py-2 text-sm"
          >
            <option value="">Tous les statuts</option>
            <option value="actif">Actifs</option>
            <option value="suspendu">Suspendus</option>
          </select>
        </div>
      }
    >
      {erreur ? <Alerte>{erreur}</Alerte> : null}
      {changerStatut.erreur ? <Alerte>{changerStatut.erreur}</Alerte> : null}
      {message ? <Alerte ton="succes">{message}</Alerte> : null}
      {chargement ? <Chargement /> : null}

      {!chargement && utilisateurs.length === 0 ? (
        <EtatVide>Aucun utilisateur pour ces filtres.</EtatVide>
      ) : null}

      {utilisateurs.length > 0 ? (
        <div className="mt-3 overflow-x-auto">
          <table className={classesTableau}>
            <thead>
              <tr>
                <th className={classesTh}>Utilisateur</th>
                <th className={classesTh}>Rôle</th>
                <th className={classesTh}>Contact</th>
                <th className={classesTh}>Marché</th>
                <th className={classesTh}>Statut</th>
                <th className={classesTh}>Dernière connexion</th>
                <th className={classesTh}>Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-encre-100">
              {utilisateurs.map((utilisateur) => {
                const estMoi = utilisateur.id === compteConnecte?.id;

                return (
                  <tr key={utilisateur.id}>
                    <td className={classesTd}>
                      <div className="font-medium text-encre-900">
                        {[utilisateur.prenom, utilisateur.nom]
                          .filter(Boolean)
                          .join(' ')}
                      </div>
                      {utilisateur.fournisseur ? (
                        <div className="text-xs text-encre-500">
                          Fournisseur #{utilisateur.fournisseur.id}
                        </div>
                      ) : null}
                    </td>
                    <td className={classesTd}>{LIBELLES_ROLE[utilisateur.role]}</td>
                    <td className={classesTd}>
                      <div>{utilisateur.telephone}</div>
                      <div className="text-xs text-encre-500">
                        {utilisateur.email ?? '—'}
                      </div>
                    </td>
                    <td className={classesTd}>{utilisateur.marche_id ?? '—'}</td>
                    <td className={classesTd}>
                      <Badge ton={utilisateur.statut === 'actif' ? 'succes' : 'danger'}>
                        {utilisateur.statut === 'actif' ? 'Actif' : 'Suspendu'}
                      </Badge>
                    </td>
                    <td className={classesTd}>
                      {formaterDateHeure(utilisateur.derniere_connexion)}
                    </td>
                    <td className={classesTd}>
                      {estMoi ? (
                        <span className="text-xs text-encre-400">Compte courant</span>
                      ) : utilisateur.statut === 'actif' ? (
                        <button
                          type="button"
                          onClick={() => void basculer(utilisateur.id, 'suspendu')}
                          disabled={changerStatut.enCours}
                          className={classesBoutonDanger}
                        >
                          Suspendre
                        </button>
                      ) : (
                        <button
                          type="button"
                          onClick={() => void basculer(utilisateur.id, 'actif')}
                          disabled={changerStatut.enCours}
                          className={classesBoutonSecondaire}
                        >
                          Réactiver
                        </button>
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
