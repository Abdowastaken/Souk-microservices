import { CheckCircle2, Circle, XCircle } from 'lucide-react';
import {
  LIBELLES_ACTEUR,
  LIBELLES_STATUT_COMMANDE_CLIENT,
  formaterDateHeure,
  formaterKg,
  formaterMontant,
  formaterPrixKg,
} from '../i18n/libelles';
import { TEXTES_COMMANDES_CLIENT } from '../i18n/textes';
import { TON_STATUT_COMMANDE_CLIENT } from '../pages/client/commun';
import { Badge, EmptyState } from './ui';

const T = TEXTES_COMMANDES_CLIENT;
const STATUTS_ECHEC = ['refusee', 'annulee'];

/** Composants partagés par l'espace client et l'espace marchand (commandes_client). */

export function BadgeStatutCommandeClient({ statut }) {
  return (
    <Badge ton={TON_STATUT_COMMANDE_CLIENT[statut] ?? 'neutre'}>
      {LIBELLES_STATUT_COMMANDE_CLIENT[statut] ?? statut}
    </Badge>
  );
}

/**
 * Frise chronologique construite uniquement depuis `historique` renvoyé par
 * l'API (statut, auteur, motif, date) : aucune étape supposée.
 */
export function HistoriqueCommande({ historique = [] }) {
  if (!historique.length) {
    return <EmptyState compact titre={T.historiqueVide} />;
  }

  return (
    <ol className="relative space-y-5 border-l-2 border-encre-100 pl-6">
      {historique.map((etape, index) => {
        const echec = STATUTS_ECHEC.includes(etape.statut);
        const derniere = index === historique.length - 1;
        const Icone = echec ? XCircle : derniere ? Circle : CheckCircle2;

        return (
          <li key={`${etape.statut}-${etape.created_at}-${index}`} className="relative">
            <span
              aria-hidden="true"
              className={`absolute -left-[35px] top-0 flex h-6 w-6 items-center justify-center rounded-full bg-white ring-4 ring-white ${
                echec ? 'text-tomate-600' : derniere ? 'text-agrume-600' : 'text-souk-600'
              }`}
            >
              <Icone className="h-5 w-5" />
            </span>
            <p className="flex flex-wrap items-center gap-2 text-sm font-semibold text-encre-900">
              {LIBELLES_STATUT_COMMANDE_CLIENT[etape.statut] ?? etape.statut}
              {etape.acteur_role ? (
                <span className="font-normal text-encre-500">{T.par(LIBELLES_ACTEUR[etape.acteur_role] ?? etape.acteur_role)}</span>
              ) : null}
            </p>
            <p className="text-xs text-encre-500">
              <time dateTime={etape.created_at}>{formaterDateHeure(etape.created_at)}</time>
            </p>
            {etape.motif ? <p className="mt-1 rounded-lg bg-encre-50 px-3 py-2 text-sm text-encre-700">{etape.motif}</p> : null}
          </li>
        );
      })}
    </ol>
  );
}

/** Lignes et montants tels qu'enregistrés dans la commande (prix copiés à la validation). */
export function LignesCommande({ commande }) {
  return (
    <div>
      <ul className="divide-y divide-encre-100 text-sm">
        {(commande.lignes ?? []).map((ligne) => (
          <li key={ligne.id} className="flex items-center justify-between gap-3 py-2.5">
            <span className="min-w-0">
              <span className="font-semibold text-encre-900">{ligne.produit_nom}</span>{' '}
              <span className="text-encre-500">{T.ligne(formaterKg(ligne.quantite_kg, 1), formaterPrixKg(ligne.prix_kg))}</span>
            </span>
            <span className="shrink-0 font-semibold tabular-nums">{formaterMontant(ligne.sous_total)} DH</span>
          </li>
        ))}
      </ul>
      <dl className="mt-3 space-y-1.5 border-t border-encre-100 pt-3 text-sm">
        <div className="flex justify-between">
          <dt className="text-encre-600">{T.sousTotal}</dt>
          <dd className="tabular-nums">{formaterMontant(commande.sous_total)} DH</dd>
        </div>
        {commande.mode_reception === 'livraison' ? (
          <div className="flex justify-between">
            <dt className="text-encre-600">{T.frais}</dt>
            <dd className="tabular-nums">{formaterMontant(commande.frais_livraison)} DH</dd>
          </div>
        ) : null}
        <div className="flex items-baseline justify-between text-base">
          <dt className="font-semibold text-encre-900">{T.total}</dt>
          <dd className="font-display text-xl font-semibold tabular-nums text-souk-800">{formaterMontant(commande.montant_total)} DH</dd>
        </div>
      </dl>
    </div>
  );
}
