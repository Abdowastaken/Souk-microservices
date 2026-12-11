import { useMemo, useState, type FormEvent } from 'react';
import { commandesApi } from '../../api/commandesApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import type { EtatStrikes } from '../../types/commandes';
import { Alerte, Badge, Carte, Champ, Chargement, EtatVide } from '../../components/ui';
import {
  classesBoutonDanger,
  classesBoutonSecondaire,
  classesChamp,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

export function StrikesSection() {
  const commandes = useRequete('commandes-strikes', () =>
    commandesApi.listerCommandes(),
  );

  const fournisseurs = useMemo(() => {
    const comptes = new Map<string, number>();

    for (const commande of commandes.donnees ?? []) {
      comptes.set(
        commande.fournisseur_id,
        (comptes.get(commande.fournisseur_id) ?? 0) + 1,
      );
    }

    return [...comptes.entries()].sort((a, b) => b[1] - a[1]);
  }, [commandes.donnees]);

  const ids = fournisseurs.map(([id]) => id).join(',');

  const etats = useRequete<EtatStrikes[]>(
    `etats-strikes-${ids}`,
    async () => {
      if (!ids) {
        return [];
      }

      return Promise.all(
        ids.split(',').map((id) => commandesApi.etatStrikes(id)),
      );
    },
  );

  const [fournisseurCible, setFournisseurCible] = useState<string | null>(null);
  const [motif, setMotif] = useState('');
  const [dateFin, setDateFin] = useState('');
  const [message, setMessage] = useState<string | null>(null);

  const suspendre = useAction(
    (fournisseurId: string, motifSuspension: string, fin: string) =>
      commandesApi.suspendreFournisseur(fournisseurId, {
        motif: motifSuspension,
        date_fin: fin || undefined,
      }),
  );

  function ouvrirSuspension(fournisseurId: string) {
    setFournisseurCible(fournisseurId);
    setMotif('');
    setDateFin('');
    setMessage(null);
    suspendre.reinitialiser();
  }

  async function soumettre(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();

    if (!fournisseurCible) {
      return;
    }

    const resultat = await suspendre.executer(fournisseurCible, motif, dateFin);

    if (resultat) {
      setMessage(`Fournisseur ${fournisseurCible} suspendu sur ce marché.`);
      setFournisseurCible(null);
      etats.recharger();
      commandes.recharger();
    }
  }

  const parFournisseur = new Map(
    (etats.donnees ?? []).map((etat) => [etat.fournisseur_id, etat]),
  );

  return (
    <div className="space-y-5">
      <Carte
        titre="Strikes des fournisseurs"
        description="L’alerte apparaît au seuil d’alerte du marché ; la suspension n’est autorisée qu’au seuil de suspension."
      >
        {commandes.erreur ? <Alerte>{commandes.erreur}</Alerte> : null}
        {etats.erreur ? <Alerte>{etats.erreur}</Alerte> : null}
        {message ? <Alerte ton="succes">{message}</Alerte> : null}
        {commandes.chargement || etats.chargement ? <Chargement /> : null}

        {!commandes.chargement && fournisseurs.length === 0 ? (
          <EtatVide>
            Aucun fournisseur n’a encore reçu de commande sur ce marché.
          </EtatVide>
        ) : null}

        {fournisseurs.length > 0 ? (
          <div className="overflow-x-auto">
            <table className={classesTableau}>
              <thead>
                <tr>
                  <th className={classesTh}>Fournisseur</th>
                  <th className={classesTh}>Commandes</th>
                  <th className={classesTh}>Strikes actifs</th>
                  <th className={classesTh}>Seuil alerte</th>
                  <th className={classesTh}>Seuil suspension</th>
                  <th className={classesTh}>État</th>
                  <th className={classesTh}>Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {fournisseurs.map(([fournisseurId, nombreCommandes]) => {
                  const etat = parFournisseur.get(fournisseurId);

                  return (
                    <tr key={fournisseurId}>
                      <td className={classesTd}>
                        <span className="font-medium text-encre-900">
                          Fournisseur #{fournisseurId}
                        </span>
                      </td>
                      <td className={classesTd}>{nombreCommandes}</td>
                      <td className={classesTd}>
                        {etat ? (
                          <span
                            className={
                              etat.alerte
                                ? 'font-semibold text-red-600'
                                : 'text-encre-700'
                            }
                          >
                            {etat.strikes_actifs}
                          </span>
                        ) : (
                          '—'
                        )}
                      </td>
                      <td className={classesTd}>
                        {etat?.seuil_alerte_strikes ?? '—'}
                      </td>
                      <td className={classesTd}>
                        {etat?.seuil_suspension_strikes ?? '—'}
                      </td>
                      <td className={classesTd}>
                        <div className="flex flex-wrap gap-1">
                          {etat?.suspension_en_cours ? (
                            <Badge ton="danger">Suspendu</Badge>
                          ) : etat?.suspension_possible ? (
                            <Badge ton="danger">Suspension possible</Badge>
                          ) : etat?.alerte ? (
                            <Badge ton="alerte">Alerte</Badge>
                          ) : (
                            <Badge ton="succes">Sous contrôle</Badge>
                          )}
                        </div>
                      </td>
                      <td className={classesTd}>
                        {etat?.suspension_possible && !etat.suspension_en_cours ? (
                          <button
                            type="button"
                            onClick={() => ouvrirSuspension(fournisseurId)}
                            className={classesBoutonDanger}
                          >
                            Suspendre
                          </button>
                        ) : (
                          <span className="text-xs text-encre-400">—</span>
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

      {fournisseurCible ? (
        <Carte titre={`Suspendre le fournisseur #${fournisseurCible}`}>
          <form onSubmit={(evenement) => void soumettre(evenement)} className="max-w-xl space-y-4">
            {suspendre.erreur ? <Alerte>{suspendre.erreur}</Alerte> : null}
            <Champ libelle="Motif de la suspension">
              <input
                required
                value={motif}
                onChange={(evenement) => setMotif(evenement.target.value)}
                className={classesChamp}
                placeholder="Répétition d’écarts de poids…"
              />
            </Champ>
            <Champ
              libelle="Fin de suspension (facultatif)"
              aide="Laisser vide pour une suspension sans échéance."
            >
              <input
                type="datetime-local"
                value={dateFin}
                onChange={(evenement) => setDateFin(evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <div className="flex gap-2">
              <button
                type="submit"
                disabled={suspendre.enCours || motif.trim() === ''}
                className={classesBoutonDanger}
              >
                {suspendre.enCours ? 'Suspension…' : 'Confirmer la suspension'}
              </button>
              <button
                type="button"
                onClick={() => setFournisseurCible(null)}
                className={classesBoutonSecondaire}
              >
                Annuler
              </button>
            </div>
          </form>
        </Carte>
      ) : null}
    </div>
  );
}
