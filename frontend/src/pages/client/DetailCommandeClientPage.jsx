import { useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowLeft, RefreshCw, XCircle } from 'lucide-react';
import { commandesClientApi } from '../../api/commandesClientApi';
import { BadgeStatutCommandeClient, HistoriqueCommande, LignesCommande } from '../../components/CommandeClient';
import { SuiviLivraisonClient } from '../../components/livraison/SuiviLivraisonClient';
import { Alerte, Badge, Button, Card, Modal, Skeleton } from '../../components/ui';
import { useToast } from '../../context/ToastContext';
import { useAction } from '../../hooks/useAction';
import { useActualisation } from '../../hooks/useActualisation';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_MODE_RECEPTION,
  LIBELLES_STATUT_PAIEMENT,
  formaterDate,
  formaterDateHeure,
} from '../../i18n/libelles';
import { TEXTES_ACHAT, TEXTES_COMMANDES_CLIENT, TEXTES_SUIVI_LIVRAISON, TEXTES_UI } from '../../i18n/textes';
import { useEcouteTempsReel } from '../../realtime/TempsReelContext';
import { ACTUALISATION_MS } from './commun';

const T = TEXTES_COMMANDES_CLIENT;

function Info({ libelle, children }) {
  return (
    <div>
      <dt className="text-xs uppercase tracking-wide text-encre-500">{libelle}</dt>
      <dd className="font-semibold text-encre-900">{children}</dd>
    </div>
  );
}

/**
 * Détail d'une commande client (repris de b70cf22) : frise construite depuis
 * l'historique de l'API, actualisée toutes les 30 s tant que la commande
 * n'est pas terminée. « Annuler » n'apparaît que si l'API le propose.
 */
export function DetailCommandeClientPage({ id }) {
  const { afficher } = useToast();
  const [confirmer, setConfirmer] = useState(false);
  const requete = useRequete(`commande-client-${id}`, (signal) => commandesClientApi.detail(id, signal));
  const commande = requete.donnees;
  const annulation = useAction(commandesClientApi.annuler);

  useActualisation(Boolean(commande && !commande.terminee), requete.recharger, ACTUALISATION_MS);

  // Étapes de livraison poussées en temps réel (canal privé du client).
  useEcouteTempsReel({
    surNotification: (notification) => {
      if (String(notification.donnees?.commande_id) === String(id)) {
        requete.recharger();
      }
    },
    surResynchronisation: requete.recharger,
  });

  async function annuler() {
    const resultat = await annulation.executer(id);
    setConfirmer(false);

    if (resultat) {
      afficher(T.annulee);
      requete.recharger();
    }
  }

  return (
    <div className="space-y-5">
      <Link to="/client/commandes" className="inline-flex items-center gap-1.5 text-sm font-semibold text-souk-700 hover:underline">
        <ArrowLeft aria-hidden="true" className="h-4 w-4" />
        {T.retour}
      </Link>

      {requete.erreur && !commande ? (
        <Alerte action={<Button variante="secondaire" onClick={requete.recharger}>{TEXTES_UI.reessayer}</Button>}>
          {requete.erreur}
        </Alerte>
      ) : !commande ? (
        <div className="grid gap-5 lg:grid-cols-[1fr_22rem]" aria-busy="true">
          <Skeleton className="h-64 w-full rounded-2xl" />
          <Skeleton className="h-64 w-full rounded-2xl" />
        </div>
      ) : (
        <>
          <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 className="flex flex-wrap items-center gap-3 font-display text-2xl font-semibold">
              {T.numero(commande.id)}
              <BadgeStatutCommandeClient statut={commande.statut} />
            </h2>
            {!commande.terminee ? (
              <p className="inline-flex items-center gap-1.5 text-xs text-encre-500" aria-live="polite">
                <RefreshCw aria-hidden="true" className={`h-3.5 w-3.5 ${requete.chargement ? 'animate-spin' : ''}`} />
                {T.actualisation}
              </p>
            ) : null}
          </div>

          {commande.statut === 'prete_a_livrer' && commande.livraison_etape !== 'vers_marche' && commande.livraison_etape !== 'sans_livreur' ? (
            <Alerte ton="info">{T.attenteLivreur}</Alerte>
          ) : null}
          {commande.statut === 'prete_a_recuperer' ? <Alerte ton="info">{T.pretRetrait}</Alerte> : null}
          {commande.motif && ['refusee', 'annulee'].includes(commande.statut) ? (
            <Alerte ton="neutre" titre={T.motif}>{commande.motif}</Alerte>
          ) : null}
          {requete.erreur ? <Alerte ton="alerte">{requete.erreur}</Alerte> : null}

          <div className="grid gap-5 lg:grid-cols-[1fr_22rem]">
            <div className="space-y-5">
              {commande.mode_reception === 'livraison' ? (
                <Card titre={TEXTES_SUIVI_LIVRAISON.titre}>
                  <SuiviLivraisonClient commande={commande} />
                </Card>
              ) : null}
              <Card titre={T.suivi}>
                <HistoriqueCommande historique={commande.historique} />
              </Card>
              <Card
                titre={T.produitsTitre}
                description={`${TEXTES_ACHAT.chezMarchand(commande.marchand_nom, commande.marchand_id)}${
                  commande.marche_nom ? ` · ${commande.marche_nom}` : ''
                }`}
              >
                <LignesCommande commande={commande} />
              </Card>
            </div>

            <Card titre={T.reception}>
              <dl className="space-y-3 text-sm">
                <Info libelle={T.mode}>{LIBELLES_MODE_RECEPTION[commande.mode_reception]}</Info>
                {commande.mode_reception === 'livraison' ? (
                  <Info libelle={T.adresse}>{[commande.adresse_livraison, commande.ville].filter(Boolean).join(', ')}</Info>
                ) : null}
                <Info libelle={T.telephone}>{commande.telephone_contact}</Info>
                {commande.date_souhaitee ? <Info libelle={T.dateSouhaitee}>{formaterDate(commande.date_souhaitee)}</Info> : null}
                {commande.note ? <Info libelle={T.note}>{commande.note}</Info> : null}
                <Info libelle={T.paiement}>
                  <Badge ton={commande.statut_paiement === 'paye' ? 'succes' : 'neutre'}>
                    {LIBELLES_STATUT_PAIEMENT[commande.statut_paiement] ?? commande.statut_paiement}
                  </Badge>
                </Info>
                <Info libelle={T.passeeLe}>{formaterDateHeure(commande.created_at)}</Info>
              </dl>

              {commande.actions?.includes('annuler') ? (
                <div className="mt-5 space-y-2 border-t border-encre-100 pt-4">
                  {annulation.erreur ? <Alerte>{annulation.erreur}</Alerte> : null}
                  <Button variante="danger" icone={XCircle} className="w-full" onClick={() => setConfirmer(true)}>
                    {T.annuler}
                  </Button>
                  <p className="text-xs text-encre-500">{T.annulableAide}</p>
                </div>
              ) : null}
            </Card>
          </div>

          <Modal
            ouvert={confirmer}
            titre={T.annulerConfirmer}
            description={T.annulerTexte}
            onFermer={() => setConfirmer(false)}
            pied={
              <>
                <Button variante="secondaire" onClick={() => setConfirmer(false)}>{T.garder}</Button>
                <Button variante="danger" enCours={annulation.enCours} onClick={() => void annuler()}>{T.annulerOui}</Button>
              </>
            }
          />
        </>
      )}
    </div>
  );
}
