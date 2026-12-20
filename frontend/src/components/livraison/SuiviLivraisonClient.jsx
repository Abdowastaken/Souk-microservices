import { Check, ShieldCheck, XCircle } from 'lucide-react';
import { TEXTES_SUIVI_LIVRAISON } from '../../i18n/textes';
import { Alerte } from '../ui';

const T = TEXTES_SUIVI_LIVRAISON;
const ETAPES = ['preparation', 'prete', 'livreur', 'route', 'proche', 'livree'];

/**
 * Index de l'étape courante, déduit du statut de la commande et de
 * livraison_etape (copiée par le service commandes). Jamais de position.
 */
function etapeCourante(commande) {
  const { statut, livraison_etape: etape } = commande;

  switch (statut) {
    case 'livree':
      return ETAPES.length;
    case 'en_livraison':
      return etape === 'arrive' ? 4 : 3;
    case 'prete_a_livrer':
      return etape === 'vers_marche' ? 2 : 1;
    default:
      return 0;
  }
}

/** Livraison annulée après un échec (décision de stock ouverte ou prise). */
function livraisonEchouee(commande) {
  return commande.mode_reception === 'livraison' && commande.statut === 'annulee' && Boolean(commande.decision_stock) && commande.decision_stock !== 'non_applicable';
}

/**
 * Frise de la livraison côté client : préparation, prête, livreur trouvé, en
 * route, livreur proche, livrée (ou échec). Le client ne voit jamais la
 * position du livreur, seulement les étapes.
 */
export function SuiviLivraisonClient({ commande }) {
  if (commande.mode_reception !== 'livraison' || ['refusee', 'en_attente'].includes(commande.statut)) {
    return null;
  }

  const echec = livraisonEchouee(commande);

  if (commande.statut === 'annulee' && !echec) {
    return null;
  }

  const courant = echec ? -1 : etapeCourante(commande);

  return (
    <div className="space-y-4">
      <ol className="grid grid-cols-3 gap-x-2 gap-y-4 sm:grid-cols-6" aria-label={T.titre}>
        {ETAPES.map((cle, index) => {
          const franchie = index < courant;
          const enCours = index === courant;

          return (
            <li key={cle} className="text-center" aria-current={enCours ? 'step' : undefined}>
              <span
                aria-hidden="true"
                className={`mx-auto flex h-8 w-8 items-center justify-center rounded-full text-xs font-bold ${
                  franchie
                    ? 'bg-souk-600 text-white'
                    : enCours
                      ? 'bg-agrume-500 text-encre-900 motion-safe:animate-pulse'
                      : 'bg-encre-100 text-encre-500'
                }`}
              >
                {franchie ? <Check className="h-4 w-4" /> : index + 1}
              </span>
              <p className={`mt-1.5 text-xs font-semibold ${franchie || enCours ? 'text-encre-900' : 'text-encre-500'}`}>
                {T.etapes[cle]}
                <span className="sr-only">{` : ${franchie ? T.etapeFranchie : enCours ? T.etapeCourante : T.etapeAVenir}`}</span>
              </p>
            </li>
          );
        })}
      </ol>

      <div aria-live="polite">
        {echec ? (
          <Alerte ton="danger" titre={T.echec}>
            {commande.motif}
          </Alerte>
        ) : null}
        {commande.statut === 'prete_a_livrer' && commande.livraison_etape === 'sans_livreur' ? <Alerte ton="alerte">{T.sansLivreur}</Alerte> : null}
      </div>

      <p className="flex items-start gap-2 text-xs text-encre-600">
        {echec ? <XCircle aria-hidden="true" className="mt-0.5 h-3.5 w-3.5 shrink-0" /> : <ShieldCheck aria-hidden="true" className="mt-0.5 h-3.5 w-3.5 shrink-0" />}
        {T.confidentialite}
      </p>
    </div>
  );
}
