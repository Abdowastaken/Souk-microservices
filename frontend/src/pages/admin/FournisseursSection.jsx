import { useState } from 'react';
import { authApi } from '../../api/authApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import type { StatutValidation } from '../../types/auth';
import {
  LIBELLES_TYPE_FOURNISSEUR,
  LIBELLES_VALIDATION,
  formaterDate,
} from '../../i18n/libelles';
import { Alerte, Badge, Carte, Champ, Chargement, EtatVide } from '../../components/ui';
import {
  classesBoutonDanger,
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesChamp,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

export function FournisseursSection() {
  const [statut, setStatut] = useState<StatutValidation>('en_attente');
  const { donnees, chargement, erreur, recharger } = useRequete(
    `fournisseurs-${statut}`,
    () => authApi.listerFournisseurs(statut),
  );
  const [refusId, setRefusId] = useState<string | null>(null);
  const [motifRefus, setMotifRefus] = useState('');
  const [message, setMessage] = useState<string | null>(null);

  const valider = useAction((id: string) => authApi.validerFournisseur(id));
  const refuser = useAction((id: string, motif: string) =>
    authApi.refuserFournisseur(id, motif),
  );

  async function validerFournisseur(id: string) {
    setMessage(null);
    const resultat = await valider.executer(id);

    if (resultat) {
      setMessage('Dossier validé.');
      recharger();
    }
  }

  async function confirmerRefus() {
    if (!refusId) {
      return;
    }

    setMessage(null);
    const resultat = await refuser.executer(refusId, motifRefus);

    if (resultat) {
      setMessage('Dossier refusé.');
      setRefusId(null);
      setMotifRefus('');
      recharger();
    }
  }

  const fournisseurs = donnees ?? [];

  return (
    <div className="space-y-5">
      <Carte
        titre="Dossiers fournisseurs"
        description="Validez ou refusez les comptes fournisseurs en attente."
        actions={
          <select
            value={statut}
            onChange={(evenement) =>
              setStatut(evenement.target.value as StatutValidation)
            }
            className="rounded-lg border border-encre-300 bg-white px-3 py-2 text-sm"
          >
            <option value="en_attente">En attente</option>
            <option value="valide">Validés</option>
            <option value="refuse">Refusés</option>
          </select>
        }
      >
        {erreur ? <Alerte>{erreur}</Alerte> : null}
        {valider.erreur ? <Alerte>{valider.erreur}</Alerte> : null}
        {refuser.erreur ? <Alerte>{refuser.erreur}</Alerte> : null}
        {message ? <Alerte ton="succes">{message}</Alerte> : null}
        {chargement ? <Chargement /> : null}

        {!chargement && fournisseurs.length === 0 ? (
          <EtatVide>Aucun dossier dans ce statut.</EtatVide>
        ) : null}

        {fournisseurs.length > 0 ? (
          <div className="mt-3 overflow-x-auto">
            <table className={classesTableau}>
              <thead>
                <tr>
                  <th className={classesTh}>Fournisseur</th>
                  <th className={classesTh}>Contact</th>
                  <th className={classesTh}>Type</th>
                  <th className={classesTh}>Exploitation</th>
                  <th className={classesTh}>Statut</th>
                  <th className={classesTh}>Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {fournisseurs.map((fournisseur) => {
                  const utilisateur = fournisseur.utilisateur;

                  return (
                    <tr key={fournisseur.id}>
                      <td className={classesTd}>
                        <div className="font-medium text-encre-900">
                          {[utilisateur?.prenom, utilisateur?.nom]
                            .filter(Boolean)
                            .join(' ') || `Fournisseur #${fournisseur.id}`}
                        </div>
                        <div className="text-xs text-encre-500">
                          {utilisateur?.telephone ?? '—'}
                        </div>
                      </td>
                      <td className={classesTd}>
                        <div>{utilisateur?.email ?? '—'}</div>
                        <div className="text-xs text-encre-500">
                          {fournisseur.ville}
                        </div>
                      </td>
                      <td className={classesTd}>
                        {LIBELLES_TYPE_FOURNISSEUR[fournisseur.type]}
                      </td>
                      <td className={classesTd}>
                        <div>
                          {fournisseur.superficie_ha
                            ? `${fournisseur.superficie_ha} ha`
                            : '—'}
                        </div>
                        <div className="text-xs text-encre-500">
                          {fournisseur.cultures_principales ?? '—'}
                        </div>
                      </td>
                      <td className={classesTd}>
                        <Badge
                          ton={
                            fournisseur.statut_validation === 'valide'
                              ? 'succes'
                              : fournisseur.statut_validation === 'refuse'
                                ? 'danger'
                                : 'alerte'
                          }
                        >
                          {LIBELLES_VALIDATION[fournisseur.statut_validation]}
                        </Badge>
                        {fournisseur.date_validation ? (
                          <div className="mt-1 text-xs text-encre-500">
                            {formaterDate(fournisseur.date_validation)}
                          </div>
                        ) : null}
                        {fournisseur.motif_refus ? (
                          <div className="mt-1 max-w-48 whitespace-normal text-xs text-red-600">
                            {fournisseur.motif_refus}
                          </div>
                        ) : null}
                      </td>
                      <td className={classesTd}>
                        {fournisseur.statut_validation === 'en_attente' ? (
                          <div className="flex flex-wrap gap-2">
                            <button
                              type="button"
                              onClick={() => void validerFournisseur(fournisseur.id)}
                              disabled={valider.enCours}
                              className={classesBoutonPrimaire}
                            >
                              Valider
                            </button>
                            <button
                              type="button"
                              onClick={() => {
                                setRefusId(fournisseur.id);
                                setMotifRefus('');
                              }}
                              className={classesBoutonDanger}
                            >
                              Refuser
                            </button>
                          </div>
                        ) : (
                          <span className="text-xs text-encre-400">Traité</span>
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

      {refusId ? (
        <Carte titre="Motif du refus">
          <div className="max-w-xl space-y-3">
            <Champ libelle="Motif communiqué au fournisseur">
              <input
                value={motifRefus}
                onChange={(evenement) => setMotifRefus(evenement.target.value)}
                className={classesChamp}
                placeholder="Dossier incomplet, superficie non vérifiée…"
              />
            </Champ>
            <div className="flex gap-2">
              <button
                type="button"
                onClick={() => void confirmerRefus()}
                disabled={refuser.enCours || motifRefus.trim() === ''}
                className={classesBoutonDanger}
              >
                {refuser.enCours ? 'Refus…' : 'Confirmer le refus'}
              </button>
              <button
                type="button"
                onClick={() => setRefusId(null)}
                className={classesBoutonSecondaire}
              >
                Annuler
              </button>
            </div>
          </div>
        </Carte>
      ) : null}
    </div>
  );
}
