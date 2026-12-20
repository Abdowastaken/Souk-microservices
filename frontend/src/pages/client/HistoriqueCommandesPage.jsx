import { Link, useSearchParams } from 'react-router-dom';
import { ArrowRight, ChevronLeft, ChevronRight, ShoppingBasket } from 'lucide-react';
import { commandesClientApi } from '../../api/commandesClientApi';
import { BadgeStatutCommandeClient } from '../../components/CommandeClient';
import { Alerte, Button, Card, EmptyState, Select, Skeleton } from '../../components/ui';
import { useActualisation } from '../../hooks/useActualisation';
import { useRequete } from '../../hooks/useRequete';
import { LIBELLES_MODE_RECEPTION, formaterDateHeure, formaterDH } from '../../i18n/libelles';
import { TEXTES_ACHAT, TEXTES_COMMANDES_CLIENT, TEXTES_UI } from '../../i18n/textes';
import { classesBoutonPrimaire, classesBoutonSecondaire } from '../../styles/ui';
import { ACTUALISATION_MS, OPTIONS_STATUT_COMMANDE_CLIENT } from './commun';

const T = TEXTES_COMMANDES_CLIENT;
const PAR_PAGE = 10;

/** Historique du client (repris de b70cf22) : GET /commandes/client, filtre statut, pagination. */
export function HistoriqueCommandesPage() {
  const [parametres, setParametres] = useSearchParams();
  const statut = parametres.get('statut') ?? '';
  const page = Math.max(1, Number(parametres.get('page')) || 1);

  const requete = useRequete(`commandes-client-${statut}-${page}`, (signal) =>
    commandesClientApi.lister({ statut, page, par_page: PAR_PAGE }, signal),
  );
  const commandes = requete.donnees?.commandes ?? [];
  const pagination = requete.donnees?.pagination;

  // Tant qu'une commande affichée est en cours, la liste se met à jour seule.
  useActualisation(commandes.some((c) => !c.terminee), requete.recharger, ACTUALISATION_MS);

  function modifier(changements) {
    const suivant = new URLSearchParams(parametres);

    for (const [cle, valeur] of Object.entries(changements)) {
      if (!valeur || (cle === 'page' && valeur === 1)) {
        suivant.delete(cle);
      } else {
        suivant.set(cle, String(valeur));
      }
    }

    setParametres(suivant, { replace: true });
  }

  return (
    <Card
      titre={T.titre}
      description={T.description}
      actions={
        <div className="w-56">
          <Select
            libelle={T.statut}
            value={statut}
            onChange={(e) => modifier({ statut: e.target.value, page: 1 })}
            placeholder={T.tous}
            options={OPTIONS_STATUT_COMMANDE_CLIENT}
          />
        </div>
      }
    >
      {requete.erreur ? (
        <Alerte action={<Button variante="secondaire" onClick={requete.recharger}>{TEXTES_UI.reessayer}</Button>}>
          {requete.erreur}
        </Alerte>
      ) : requete.chargement && !requete.donnees ? (
        <div className="space-y-3" aria-busy="true">
          {Array.from({ length: 4 }, (_, i) => <Skeleton key={i} className="h-16 w-full" />)}
        </div>
      ) : commandes.length === 0 ? (
        <EmptyState
          titre={statut ? T.aucuneFiltre : T.aucune}
          description={statut ? undefined : T.aucuneAide}
          action={
            statut ? null : (
              <Link to="/client" className={classesBoutonPrimaire}>
                <ShoppingBasket aria-hidden="true" className="h-4 w-4" />
                {TEXTES_ACHAT.panier.parcourir}
              </Link>
            )
          }
        />
      ) : (
        <ul className="divide-y divide-encre-100">
          {commandes.map((commande) => (
            <li key={commande.id} className="flex flex-wrap items-center justify-between gap-3 py-4">
              <div className="min-w-0">
                <p className="flex flex-wrap items-center gap-2 font-semibold text-encre-900">
                  {T.numero(commande.id)}
                  <BadgeStatutCommandeClient statut={commande.statut} />
                </p>
                <p className="mt-0.5 text-xs text-encre-500">
                  {formaterDateHeure(commande.created_at)} · {T.produits(commande.lignes?.length ?? 0)} ·{' '}
                  {LIBELLES_MODE_RECEPTION[commande.mode_reception]} · {TEXTES_ACHAT.marchand(commande.marchand_nom, commande.marchand_id)}
                  {commande.marche_nom ? ` · ${commande.marche_nom}` : ''}
                </p>
              </div>
              <div className="flex items-center gap-3">
                <span className="font-display text-lg font-semibold tabular-nums text-souk-800">{formaterDH(commande.montant_total)}</span>
                <Link to={`/client/commandes/${commande.id}`} className={classesBoutonSecondaire} aria-label={`${T.detail} : ${T.numero(commande.id)}`}>
                  {T.detail}
                  <ArrowRight aria-hidden="true" className="h-4 w-4" />
                </Link>
              </div>
            </li>
          ))}
        </ul>
      )}

      {pagination && pagination.derniere_page > 1 ? (
        <nav aria-label="Pagination" className="mt-4 flex items-center justify-center gap-3">
          <Button variante="secondaire" icone={ChevronLeft} disabled={page <= 1} onClick={() => modifier({ page: page - 1 })}>
            {TEXTES_UI.precedent}
          </Button>
          <span className="text-sm font-medium text-encre-700">{TEXTES_UI.page(pagination.page, pagination.derniere_page)}</span>
          <Button variante="secondaire" disabled={page >= pagination.derniere_page} onClick={() => modifier({ page: page + 1 })}>
            {TEXTES_UI.suivant}
            <ChevronRight aria-hidden="true" className="h-4 w-4" />
          </Button>
        </nav>
      ) : null}
    </Card>
  );
}
