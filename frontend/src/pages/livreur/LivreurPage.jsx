import { CheckCircle2, Clock3, XCircle } from 'lucide-react';
import { marcheApi } from '../../api/marcheApi';
import { useAuth } from '../../context/AuthContext';
import { useRequete } from '../../hooks/useRequete';
import { LIBELLES_VEHICULE, formaterDate } from '../../i18n/libelles';
import { TEXTES_LIVREUR, TEXTES_SUIVI_LIVRAISON, TITRES_ESPACE } from '../../i18n/textes';
import { Alerte, Card, EnTetePage, Skeleton } from '../../components/ui';
import { EspaceLivraison } from './EspaceLivraison';

const T = TEXTES_LIVREUR;

const APPARENCE = {
  en_attente: { icone: Clock3, classes: 'bg-safran-50 text-safran-800 ring-safran-200', etape: 1 },
  valide: { icone: CheckCircle2, classes: 'bg-souk-50 text-souk-800 ring-souk-200', etape: 2 },
  refuse: { icone: XCircle, classes: 'bg-tomate-50 text-tomate-700 ring-tomate-200', etape: 2 },
};

/**
 * Espace livreur : statut de validation (GET /auth/moi), puis, pour un compte
 * validé seulement, disponibilité GPS, offres de course une à une et course en
 * cours (EspaceLivraison). Non validé : ni disponibilité ni course.
 */
export function LivreurPage() {
  const { utilisateur } = useAuth();
  const livreur = utilisateur.livreur;
  const [titre, description] = TITRES_ESPACE.livreur;
  const marches = useRequete('marches-publics', () => marcheApi.listerMarchesPublics());
  const marche = (marches.donnees ?? []).find((m) => String(m.id) === String(utilisateur.marche_id));

  if (!livreur) {
    return (
      <div className="space-y-6">
        <EnTetePage titre={titre} description={description} />
        <Alerte>{T.profilAbsent}</Alerte>
      </div>
    );
  }

  const statut = livreur.statut_validation;
  const { icone: Icone, classes, etape } = APPARENCE[statut] ?? APPARENCE.en_attente;

  return (
    <div className="space-y-6">
      <EnTetePage titre={titre} description={description} />

      <Card titre={T.statut}>
        <div className={`flex flex-col gap-4 rounded-2xl p-5 ring-1 ring-inset sm:flex-row sm:items-start ${classes}`} role="status">
          <Icone aria-hidden="true" className="h-8 w-8 shrink-0" />
          <div className="min-w-0">
            <p className="font-display text-xl font-semibold">{T[statut]?.titre}</p>
            <p className="mt-1 text-sm">{T[statut]?.texte}</p>
            {statut === 'refuse' && livreur.motif_refus ? (
              <p className="mt-3 rounded-lg bg-white/70 px-3 py-2 text-sm">
                <span className="font-semibold">{T.motif} : </span>
                {livreur.motif_refus}
              </p>
            ) : null}
            {livreur.date_validation ? <p className="mt-2 text-xs">{T.validationLe(formaterDate(livreur.date_validation))}</p> : null}
          </div>
        </div>

        <ol className="mt-6 grid grid-cols-3 gap-2" aria-label={T.statut}>
          {T.etapes.map((libelle, index) => {
            const atteinte = index <= etape;
            const echec = statut === 'refuse' && index === 2;

            return (
              <li key={libelle} className="text-center">
                <div className={`h-1.5 rounded-full ${atteinte ? (echec ? 'bg-tomate-500' : 'bg-souk-500') : 'bg-encre-200'}`} />
                <p className={`mt-2 text-xs font-semibold ${atteinte ? 'text-encre-900' : 'text-encre-500'}`}>
                  {libelle}
                  <span className="sr-only">{` : ${atteinte ? TEXTES_SUIVI_LIVRAISON.etapeFranchie : TEXTES_SUIVI_LIVRAISON.etapeAVenir}`}</span>
                </p>
              </li>
            );
          })}
        </ol>
      </Card>

      {statut === 'valide' ? <EspaceLivraison vehicule={livreur.type_vehicule} /> : <Alerte ton="info">{T.nonValide}</Alerte>}

      <Card titre={T.informations}>
        <dl className="grid gap-5 sm:grid-cols-2">
          <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-encre-500">{T.vehicule}</dt>
            <dd className="mt-0.5 font-medium text-encre-900">{LIBELLES_VEHICULE[livreur.type_vehicule] ?? livreur.type_vehicule}</dd>
          </div>
          <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-encre-500">{T.zone}</dt>
            <dd className="mt-0.5 font-medium text-encre-900">{livreur.zone_livraison || '—'}</dd>
          </div>
          <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-encre-500">{T.marche}</dt>
            <dd className="mt-0.5 font-medium text-encre-900">
              {marches.chargement ? <Skeleton className="h-5 w-40" /> : marche ? `${marche.nom}${marche.ville ? ` · ${marche.ville}` : ''}` : `#${utilisateur.marche_id}`}
            </dd>
          </div>
          <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-encre-500">{T.inscritLe}</dt>
            <dd className="mt-0.5 font-medium text-encre-900">{formaterDate(livreur.cree_le)}</dd>
          </div>
        </dl>
      </Card>
    </div>
  );
}
