import { Alerte, Badge, Carte, EtatVide } from './ui';
import {
  LIBELLES_ACTEUR_LIVRAISON,
  LIBELLES_STATUT_LIVRAISON,
  formaterDate,
  formaterDateHeure,
  formaterKg,
  formaterMontant,
  montantLigne,
} from '../i18n/libelles';
import { classesTableau, classesTd, classesTh } from '../styles/ui';

const TON_STATUT = {
  a_affecter: 'alerte',
  acceptee: 'info',
  en_cours: 'info',
  livree: 'succes',
  echec: 'danger',
};

export function BadgeStatutLivraison({ statut }) {
  return (
    <Badge ton={TON_STATUT[statut] ?? 'neutre'}>
      {LIBELLES_STATUT_LIVRAISON[statut] ?? statut}
    </Badge>
  );
}

function nomClient(livraison) {
  const nom = [livraison.client_prenom, livraison.client_nom]
    .filter(Boolean)
    .join(' ');

  return nom || `Client #${livraison.client_id}`;
}

/**
 * Suivi complet d'une mission : contact, adresse, montant, lignes et
 * historique. Composant de présentation pur : les données et les actions
 * éventuelles sont fournies par la page appelante.
 */
export function SuiviLivraison({ livraison, actions = null }) {
  if (!livraison) {
    return null;
  }

  const lignes = livraison.lignes ?? livraison.lignes_json ?? [];
  const historique = livraison.historique ?? [];

  return (
    <Carte
      titre={`Livraison #${livraison.id}`}
      description={`Commande #${livraison.commande_id} — ${LIBELLES_STATUT_LIVRAISON[livraison.statut] ?? livraison.statut}`}
      actions={actions}
    >
      <div className="space-y-5">
        {livraison.motif_echec ? (
          <Alerte ton="danger">
            Motif de l’échec : {livraison.motif_echec}
          </Alerte>
        ) : null}

        <div className="grid gap-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
          <div className="rounded-lg border border-encre-200 bg-encre-50 p-3">
            <p className="text-xs uppercase tracking-wide text-encre-500">
              Client
            </p>
            <p className="mt-1 font-medium text-encre-900">
              {nomClient(livraison)}
            </p>
            <p className="text-xs text-encre-500">
              {livraison.telephone_client}
            </p>
            <div className="mt-2">
              <BadgeStatutLivraison statut={livraison.statut} />
            </div>
          </div>

          <div className="rounded-lg border border-encre-200 bg-encre-50 p-3">
            <p className="text-xs uppercase tracking-wide text-encre-500">
              Adresse de livraison
            </p>
            <p className="mt-1 font-medium text-encre-900">
              {livraison.adresse}
            </p>
            <p className="text-xs text-encre-500">{livraison.ville}</p>
          </div>

          <div className="rounded-lg border border-encre-200 bg-encre-50 p-3">
            <p className="text-xs uppercase tracking-wide text-encre-500">
              Montant total
            </p>
            <p className="mt-1 font-semibold text-souk-800">
              {formaterMontant(livraison.montant_total)} DH
            </p>
            <p className="text-xs text-encre-500">
              Marchand #{livraison.marchand_id}
            </p>
          </div>

          <div className="rounded-lg border border-encre-200 bg-encre-50 p-3">
            <p className="text-xs uppercase tracking-wide text-encre-500">
              Dates
            </p>
            <p className="mt-1 text-encre-800">
              Souhaitée : {formaterDate(livraison.date_souhaitee)}
            </p>
            <p className="text-xs text-encre-500">
              Livrée le : {formaterDate(livraison.date_reelle)}
            </p>
          </div>
        </div>

        <div>
          <h3 className="mb-2 text-sm font-semibold text-encre-900">
            Lignes de la commande
          </h3>
          {lignes.length === 0 ? (
            <EtatVide>Aucune ligne de commande rattachée à cette mission.</EtatVide>
          ) : (
            <div className="overflow-x-auto">
              <table className={classesTableau}>
                <thead>
                  <tr>
                    <th className={classesTh}>Produit</th>
                    <th className={classesTh}>Quantité</th>
                    <th className={classesTh}>Prix / kg</th>
                    <th className={classesTh}>Montant</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-encre-100">
                  {lignes.map((ligne, index) => (
                    <tr key={ligne.id ?? `${ligne.produit_id ?? 'ligne'}-${index}`}>
                      <td className={classesTd}>
                        {ligne.produit_nom ?? `Produit #${ligne.produit_id}`}
                      </td>
                      <td className={classesTd}>
                        {formaterKg(ligne.quantite_kg)} kg
                      </td>
                      <td className={classesTd}>
                        {formaterMontant(ligne.prix_kg)} DH
                      </td>
                      <td className={classesTd}>
                        {formaterMontant(
                          montantLigne(ligne.quantite_kg, ligne.prix_kg),
                        )}{' '}
                        DH
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>

        <div>
          <h3 className="mb-2 text-sm font-semibold text-encre-900">
            Historique de la mission
          </h3>
          {historique.length === 0 ? (
            <EtatVide>Aucun changement de statut enregistré.</EtatVide>
          ) : (
            <ul className="space-y-2">
              {historique.map((entree) => (
                <li
                  key={entree.id}
                  className="rounded-lg border border-encre-200 bg-white p-3 text-sm"
                >
                  <div className="flex flex-wrap items-center gap-2">
                    <BadgeStatutLivraison statut={entree.nouveau_statut} />
                    <span className="text-xs text-encre-500">
                      {formaterDateHeure(entree.created_at)}
                    </span>
                    {entree.acteur_role ? (
                      <span className="text-xs text-encre-500">
                        ·{' '}
                        {LIBELLES_ACTEUR_LIVRAISON[entree.acteur_role] ??
                          entree.acteur_role}
                        {entree.acteur_id ? ` #${entree.acteur_id}` : ''}
                      </span>
                    ) : null}
                  </div>
                  {entree.commentaire ? (
                    <p className="mt-1 text-encre-700">{entree.commentaire}</p>
                  ) : null}
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>
    </Carte>
  );
}
