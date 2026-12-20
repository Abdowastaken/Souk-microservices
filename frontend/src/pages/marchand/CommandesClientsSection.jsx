import { useCallback, useState } from 'react';
import {
  AlertTriangle,
  Ban,
  Check,
  ChefHat,
  ChevronLeft,
  ChevronRight,
  HandCoins,
  History,
  PackageCheck,
  PackageX,
  Phone,
  RotateCcw,
  Search,
  Truck,
  X,
} from 'lucide-react';
import { EVENEMENT_COMMANDES_CLIENT, commandesClientApi } from '../../api/commandesClientApi';
import { messageErreur } from '../../api/client';
import { livraisonApi } from '../../api/livraisonApi';
import { BadgeStatutCommandeClient, HistoriqueCommande, LignesCommande } from '../../components/CommandeClient';
import { Alerte, Badge, Button, Card, EmptyState, Modal, Select, Skeleton, Textarea } from '../../components/ui';
import { useToast } from '../../context/ToastContext';
import { useActualisation } from '../../hooks/useActualisation';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_DECISION_STOCK,
  LIBELLES_ETAPE_LIVRAISON,
  LIBELLES_MODE_RECEPTION,
  LIBELLES_STATUT_PAIEMENT,
  formaterDate,
  formaterDateHeure,
  formaterKg,
  formaterMontant,
} from '../../i18n/libelles';
import { TEXTES_COMMANDES_CLIENT, TEXTES_COMMANDES_RECUES, TEXTES_UI } from '../../i18n/textes';
import { useEcouteTempsReel } from '../../realtime/TempsReelContext';
import { ACTUALISATION_MS, OPTIONS_STATUT_COMMANDE_CLIENT } from '../client/commun';

const T = TEXTES_COMMANDES_RECUES;
const C = TEXTES_COMMANDES_CLIENT;
const PAR_PAGE = 10;

/** Actions directes (sans saisie) : nom d'action de l'API → icône. */
const ACTIONS_DIRECTES = { accepter: Check, preparer: ChefHat, prete: PackageCheck };
const CHEMIN_ACTION = { accepter: 'accepter', preparer: 'preparer', prete: 'prete', retrait_effectue: 'retrait-effectue' };

/** Étapes où un livreur a accepté la course : son prénom et son téléphone sont visibles. */
const ETAPES_AVEC_LIVREUR = ['vers_marche', 'vers_client', 'arrive'];
const TON_ETAPE = { sans_livreur: 'alerte', recherche: 'alerte', livree: 'succes', echec: 'danger', annulee: 'neutre' };

/** Prénom et téléphone du livreur, lus dans le service livraison (après acceptation seulement). */
function LivreurDeLaCommande({ commandeId, etape }) {
  const requete = useRequete(`livraison-commande-${commandeId}-${etape}`, (signal) => livraisonApi.parCommande(commandeId, signal));
  const livreur = requete.donnees?.livreur;

  if (requete.chargement && !requete.donnees) {
    return <Skeleton className="h-5 w-40" />;
  }

  if (!livreur?.prenom) {
    return null;
  }

  return (
    <p className="flex flex-wrap items-center gap-2 text-sm">
      <Truck aria-hidden="true" className="h-4 w-4 text-ardoise-700" />
      <span className="text-encre-600">{T.livreur} :</span>
      <span className="font-semibold text-encre-900">{livreur.prenom}</span>
      {livreur.telephone ? (
        <a
          href={`tel:${livreur.telephone}`}
          aria-label={T.appelerLivreur(livreur.prenom, livreur.telephone)}
          className="inline-flex min-h-11 items-center gap-1 font-semibold text-souk-700 hover:underline"
        >
          <Phone aria-hidden="true" className="h-3.5 w-3.5" />
          {livreur.telephone}
        </a>
      ) : null}
    </p>
  );
}

function libelleAction(nom, commande) {
  if (nom === 'prete') {
    return commande.mode_reception === 'livraison' ? T.actions.prete_livraison : T.actions.prete_retrait;
  }

  return T.actions[nom] ?? nom;
}

/** Une commande reçue : client, réception, lignes, et uniquement les actions proposées par l'API. */
function CarteCommandeRecue({ commande, onAction, enCours }) {
  const [historique, setHistorique] = useState(false);
  const actions = commande.actions ?? [];
  const nomClient = [commande.client_prenom, commande.client_nom].filter(Boolean).join(' ');

  return (
    <article
      className={`rounded-2xl border bg-white p-5 shadow-carte ${
        commande.decision_stock_requise ? 'border-agrume-300 ring-1 ring-agrume-200' : 'border-encre-200/70'
      }`}
    >
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <h3 className="flex flex-wrap items-center gap-2 font-display text-lg font-semibold">
            {C.numero(commande.id)}
            <BadgeStatutCommandeClient statut={commande.statut} />
            {commande.decision_stock_requise ? (
              <Badge ton="accent" icone={AlertTriangle}>{T.decisionRequise}</Badge>
            ) : commande.decision_stock !== 'non_applicable' ? (
              <Badge ton="neutre">{LIBELLES_DECISION_STOCK[commande.decision_stock]}</Badge>
            ) : null}
          </h3>
          <p className="mt-0.5 text-xs text-encre-500">{formaterDateHeure(commande.created_at)}</p>
        </div>
        <div className="text-right">
          <p className="font-display text-xl font-semibold tabular-nums text-souk-800">{formaterMontant(commande.montant_total)} DH</p>
          <Badge ton={commande.statut_paiement === 'paye' ? 'succes' : 'neutre'}>
            {LIBELLES_STATUT_PAIEMENT[commande.statut_paiement] ?? commande.statut_paiement}
          </Badge>
        </div>
      </header>

      <div className="mt-4 grid gap-5 md:grid-cols-[1fr_1.3fr]">
        <dl className="space-y-2.5 text-sm">
          <div>
            <dt className="text-xs uppercase tracking-wide text-encre-500">{T.client}</dt>
            <dd className="font-semibold text-encre-900">{nomClient || '—'}</dd>
            <dd>
              <a href={`tel:${commande.telephone_contact}`} className="inline-flex items-center gap-1 text-souk-700 hover:underline">
                <Phone aria-hidden="true" className="h-3.5 w-3.5" />
                {commande.telephone_contact}
              </a>
            </dd>
          </div>
          <div>
            <dt className="text-xs uppercase tracking-wide text-encre-500">{C.reception}</dt>
            <dd className="font-semibold text-encre-900">{LIBELLES_MODE_RECEPTION[commande.mode_reception]}</dd>
            {commande.mode_reception === 'livraison' ? (
              <dd className="text-encre-700">{[commande.adresse_livraison, commande.ville].filter(Boolean).join(', ')}</dd>
            ) : null}
            {commande.date_souhaitee ? <dd className="text-encre-600">{`${C.dateSouhaitee} : ${formaterDate(commande.date_souhaitee)}`}</dd> : null}
          </div>
          {commande.note ? (
            <div>
              <dt className="text-xs uppercase tracking-wide text-encre-500">{C.note}</dt>
              <dd className="rounded-lg bg-encre-50 px-3 py-2 text-encre-800">{commande.note}</dd>
            </div>
          ) : null}
          {commande.motif ? (
            <div>
              <dt className="text-xs uppercase tracking-wide text-encre-500">{C.motif}</dt>
              <dd className="text-encre-800">{commande.motif}</dd>
            </div>
          ) : null}
        </dl>
        <LignesCommande commande={commande} />
      </div>

      {commande.mode_reception === 'livraison' && commande.livraison_etape ? (
        <div className="mt-4 space-y-2 rounded-xl bg-creme/60 p-3" aria-live="polite">
          <p className="flex flex-wrap items-center gap-2 text-sm">
            <span className="text-encre-600">{T.etapeLivraison} :</span>
            <Badge ton={TON_ETAPE[commande.livraison_etape] ?? 'info'}>
              {LIBELLES_ETAPE_LIVRAISON[commande.livraison_etape] ?? commande.livraison_etape}
            </Badge>
          </p>
          {ETAPES_AVEC_LIVREUR.includes(commande.livraison_etape) && ['prete_a_livrer', 'en_livraison'].includes(commande.statut) ? (
            <LivreurDeLaCommande commandeId={commande.id} etape={commande.livraison_etape} />
          ) : null}
          {commande.statut === 'prete_a_livrer' && commande.livraison_etape === 'sans_livreur' ? (
            <Alerte
              ton="alerte"
              action={
                <Button variante="secondaire" icone={Search} enCours={enCours === 'relancer'} disabled={Boolean(enCours)} onClick={() => onAction('relancer', commande)}>
                  {T.relancer}
                </Button>
              }
            >
              {T.sansLivreur}
            </Alerte>
          ) : null}
        </div>
      ) : null}
      {commande.statut === 'prete_a_livrer' && commande.livraison_etape !== 'sans_livreur' ? (
        <p className="mt-3 text-xs text-encre-500">{T.pretLivraisonAide}</p>
      ) : null}

      <footer className="mt-4 flex flex-wrap items-center gap-2 border-t border-encre-100 pt-4">
        {actions.includes('decision_stock') ? (
          <Button variante="accent" icone={AlertTriangle} disabled={enCours} onClick={() => onAction('decision_stock', commande)}>
            {T.actions.decision_stock}
          </Button>
        ) : null}
        {Object.entries(ACTIONS_DIRECTES).map(([nom, Icone]) =>
          actions.includes(nom) ? (
            <Button key={nom} icone={Icone} enCours={enCours === nom} disabled={Boolean(enCours)} onClick={() => onAction(nom, commande)}>
              {libelleAction(nom, commande)}
            </Button>
          ) : null,
        )}
        {actions.includes('retrait_effectue') ? (
          <Button icone={HandCoins} disabled={Boolean(enCours)} onClick={() => onAction('retrait_effectue', commande)}>
            {T.actions.retrait_effectue}
          </Button>
        ) : null}
        {actions.includes('refuser') ? (
          <Button variante="secondaire" icone={X} disabled={Boolean(enCours)} onClick={() => onAction('refuser', commande)}>
            {T.actions.refuser}
          </Button>
        ) : null}
        {actions.includes('annuler') ? (
          <Button variante="danger" icone={Ban} disabled={Boolean(enCours)} onClick={() => onAction('annuler', commande)}>
            {T.actions.annuler}
          </Button>
        ) : null}
        <Button
          variante="fantome"
          icone={History}
          className="ml-auto"
          aria-expanded={historique}
          onClick={() => setHistorique((v) => !v)}
        >
          {historique ? T.masquerHistorique : T.voirHistorique}
        </Button>
      </footer>

      {historique ? (
        <div className="mt-4 rounded-xl bg-creme/60 p-4">
          <HistoriqueCommande historique={commande.historique} />
        </div>
      ) : null}
    </article>
  );
}

/** Refus ou annulation : le motif est obligatoire (3 à 255 caractères). */
function ModaleMotif({ type, commande, onFermer, onValider, enCours, erreur }) {
  const [motif, setMotif] = useState('');
  const valide = motif.trim().length >= 3;

  return (
    <Modal
      ouvert
      titre={`${T.motifTitre[type]} · ${C.numero(commande.id)}`}
      description={T.motifTexte[type]}
      onFermer={onFermer}
      pied={
        <>
          <Button variante="secondaire" onClick={onFermer}>{T.retour}</Button>
          <Button variante="danger" enCours={enCours} disabled={!valide} onClick={() => onValider(motif.trim())}>
            {T.confirmer}
          </Button>
        </>
      }
    >
      <div className="space-y-3">
        {erreur ? <Alerte>{erreur}</Alerte> : null}
        <Textarea libelle={T.motif} aide={T.motifAide} required rows={3} maxLength={255} value={motif} onChange={(e) => setMotif(e.target.value)} />
      </div>
    </Modal>
  );
}

/** « Que faire de la marchandise ? » : choix, puis confirmation avec les quantités de la commande. */
function ModaleDecisionStock({ commande, onFermer, onValider, enCours, erreur }) {
  const [choix, setChoix] = useState(null);
  const D = T.decision;

  return (
    <Modal
      ouvert
      titre={`${D.titre} · ${C.numero(commande.id)}`}
      description={choix ? D.definitive : D.texte}
      onFermer={onFermer}
      pied={
        choix ? (
          <>
            <Button variante="secondaire" onClick={() => setChoix(null)}>{T.retour}</Button>
            <Button variante={choix === 'perte' ? 'danger' : 'primaire'} enCours={enCours} onClick={() => onValider(choix)}>
              {D.valider}
            </Button>
          </>
        ) : (
          <Button variante="secondaire" onClick={onFermer}>{TEXTES_UI.annuler}</Button>
        )
      }
    >
      {erreur ? <div className="mb-3"><Alerte>{erreur}</Alerte></div> : null}
      {choix ? (
        <div className="space-y-3">
          <p className="font-semibold text-encre-900">{choix === 'perte' ? D.confirmerPerte : D.confirmerRemettre}</p>
          <ul className="divide-y divide-encre-100 rounded-xl border border-encre-100 text-sm">
            {(commande.lignes ?? []).map((ligne) => (
              <li key={ligne.id} className="flex justify-between gap-3 px-4 py-2.5">
                <span className="font-medium">{ligne.produit_nom}</span>
                <span className="tabular-nums">{formaterKg(ligne.quantite_kg, 1)} kg</span>
              </li>
            ))}
          </ul>
        </div>
      ) : (
        <div className="grid gap-3 sm:grid-cols-2">
          {[
            ['remettre_en_stock', RotateCcw, D.remettre, 'hover:border-souk-400 hover:bg-souk-50'],
            ['perte', PackageX, D.perte, 'hover:border-tomate-300 hover:bg-tomate-50'],
          ].map(([cle, Icone, [titre, texte], survol]) => (
            <button
              key={cle}
              type="button"
              onClick={() => setChoix(cle)}
              className={`flex flex-col items-start gap-2 rounded-2xl border border-encre-200 p-4 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-souk-300 ${survol}`}
            >
              <Icone aria-hidden="true" className={`h-6 w-6 ${cle === 'perte' ? 'text-tomate-600' : 'text-souk-700'}`} />
              <span className="font-semibold text-encre-900">{titre}</span>
              <span className="text-sm text-encre-600">{texte}</span>
            </button>
          ))}
        </div>
      )}
    </Modal>
  );
}

/**
 * Espace marchand : commandes des clients au détail (GET /commandes/client/recues).
 * Les boutons affichés sont exactement les `actions` renvoyées par l'API.
 */
export function CommandesClientsSection() {
  const { afficher } = useToast();
  const [statut, setStatut] = useState('');
  const [decisions, setDecisions] = useState(false);
  const [page, setPage] = useState(1);
  const [dialogue, setDialogue] = useState(null);
  const [enCours, setEnCours] = useState(null);
  const [erreurDialogue, setErreurDialogue] = useState(null);

  const filtre = { statut, decision_stock: decisions ? 'en_attente' : '', page, par_page: PAR_PAGE };
  const requete = useRequete(`commandes-recues-${statut}-${decisions}-${page}`, (signal) => commandesClientApi.listerRecues(filtre, signal));
  const attente = useRequete('commandes-recues-decisions', (signal) =>
    commandesClientApi.listerRecues({ decision_stock: 'en_attente', par_page: 1 }, signal),
  );
  const commandes = requete.donnees?.commandes ?? [];
  const pagination = requete.donnees?.pagination;
  const nombreDecisions = attente.donnees?.pagination?.total ?? 0;

  // Les nouvelles commandes et les retours du livreur arrivent sans action ici ;
  // pas d'actualisation pendant qu'une fenêtre de saisie est ouverte.
  useActualisation(!dialogue, () => {
    requete.recharger();
    attente.recharger();
  }, ACTUALISATION_MS);

  function rafraichir() {
    requete.recharger();
    attente.recharger();
    window.dispatchEvent(new Event(EVENEMENT_COMMANDES_CLIENT));
  }

  // Étapes de livraison et décisions de stock poussées en temps réel.
  useEcouteTempsReel({
    surNotification: (notification) => {
      if (notification.donnees?.commande_id && !dialogue) {
        rafraichir();
      }
    },
    surResynchronisation: () => {
      if (!dialogue) {
        requete.recharger();
        attente.recharger();
      }
    },
  });

  async function executer(nom, appel, succes) {
    setEnCours(nom);
    setErreurDialogue(null);

    try {
      await appel();
      afficher(succes);
      setDialogue(null);
      rafraichir();
    } catch (e) {
      const message = e?.code === 'marche_sans_coordonnees' ? T.marcheSansCoordonnees : messageErreur(e);

      if (dialogue) {
        setErreurDialogue(message);
      } else {
        afficher(message, 'danger');
      }
      // Le statut a pu changer entre-temps (409) : on relit la liste.
      requete.recharger();
    } finally {
      setEnCours(null);
    }
  }

  function surAction(nom, commande) {
    if (nom === 'relancer') {
      void executer(nom, () => livraisonApi.relancer(commande.id), T.relancee);
      return;
    }

    if (ACTIONS_DIRECTES[nom]) {
      void executer(nom, () => commandesClientApi.action(commande.id, CHEMIN_ACTION[nom]), T.succes[nom]);
      return;
    }

    setErreurDialogue(null);
    setDialogue({ type: nom, commande });
  }

  const fermer = useCallback(() => setDialogue(null), []);

  return (
    <div className="space-y-5">
      <Card
        titre={T.titre}
        description={T.description}
        actions={
          <div className="flex flex-wrap items-end gap-3">
            <div className="w-56">
              <Select
                libelle={T.filtreStatut}
                value={statut}
                onChange={(e) => {
                  setStatut(e.target.value);
                  setPage(1);
                }}
                placeholder={C.tous}
                options={OPTIONS_STATUT_COMMANDE_CLIENT}
              />
            </div>
            <label className="flex min-h-11 items-center gap-2 text-sm font-medium text-encre-700">
              <input
                type="checkbox"
                checked={decisions}
                onChange={(e) => {
                  setDecisions(e.target.checked);
                  setPage(1);
                }}
                className="h-4 w-4 rounded border-encre-300 text-souk-600 focus:ring-souk-300"
              />
              {T.filtreDecision}
            </label>
          </div>
        }
      >
        {nombreDecisions > 0 && !decisions ? (
          <Alerte
            ton="alerte"
            titre={T.decisionRequise}
            action={<Button variante="secondaire" onClick={() => { setDecisions(true); setPage(1); }}>{T.voirDecisions}</Button>}
          >
            {T.decisionsEnAttente(nombreDecisions)}
          </Alerte>
        ) : null}
      </Card>

      {requete.erreur && !requete.donnees ? (
        <Alerte action={<Button variante="secondaire" onClick={requete.recharger}>{TEXTES_UI.reessayer}</Button>}>{requete.erreur}</Alerte>
      ) : !requete.donnees ? (
        <div className="space-y-4" aria-busy="true">
          {Array.from({ length: 3 }, (_, i) => <Skeleton key={i} className="h-48 w-full rounded-2xl" />)}
        </div>
      ) : commandes.length === 0 ? (
        <EmptyState titre={statut || decisions ? T.aucuneFiltre : T.aucune} />
      ) : (
        <ul className="space-y-4">
          {commandes.map((commande) => (
            <li key={commande.id}>
              <CarteCommandeRecue commande={commande} onAction={surAction} enCours={enCours} />
            </li>
          ))}
        </ul>
      )}

      {pagination && pagination.derniere_page > 1 ? (
        <nav aria-label="Pagination" className="flex items-center justify-center gap-3">
          <Button variante="secondaire" icone={ChevronLeft} disabled={page <= 1} onClick={() => setPage(page - 1)}>
            {TEXTES_UI.precedent}
          </Button>
          <span className="text-sm font-medium text-encre-700">{TEXTES_UI.page(pagination.page, pagination.derniere_page)}</span>
          <Button variante="secondaire" disabled={page >= pagination.derniere_page} onClick={() => setPage(page + 1)}>
            {TEXTES_UI.suivant}
            <ChevronRight aria-hidden="true" className="h-4 w-4" />
          </Button>
        </nav>
      ) : null}

      {dialogue?.type === 'refuser' || dialogue?.type === 'annuler' ? (
        <ModaleMotif
          type={dialogue.type}
          commande={dialogue.commande}
          enCours={Boolean(enCours)}
          erreur={erreurDialogue}
          onFermer={fermer}
          onValider={(motif) =>
            void executer(
              dialogue.type,
              () =>
                dialogue.type === 'refuser'
                  ? commandesClientApi.refuser(dialogue.commande.id, motif)
                  : commandesClientApi.annuler(dialogue.commande.id, motif),
              T.succes[dialogue.type],
            )
          }
        />
      ) : null}

      {dialogue?.type === 'retrait_effectue' ? (
        <Modal
          ouvert
          titre={`${T.retraitTitre} · ${C.numero(dialogue.commande.id)}`}
          description={T.retraitTexte(`${formaterMontant(dialogue.commande.montant_total)} DH`)}
          onFermer={fermer}
          pied={
            <>
              <Button variante="secondaire" onClick={fermer}>{T.retour}</Button>
              <Button
                icone={HandCoins}
                enCours={Boolean(enCours)}
                onClick={() =>
                  void executer('retrait_effectue', () => commandesClientApi.action(dialogue.commande.id, CHEMIN_ACTION.retrait_effectue), T.succes.retrait_effectue)
                }
              >
                {T.confirmer}
              </Button>
            </>
          }
        >
          {erreurDialogue ? <Alerte>{erreurDialogue}</Alerte> : null}
        </Modal>
      ) : null}

      {dialogue?.type === 'decision_stock' ? (
        <ModaleDecisionStock
          commande={dialogue.commande}
          enCours={Boolean(enCours)}
          erreur={erreurDialogue}
          onFermer={fermer}
          onValider={(decision) =>
            void executer(
              'decision_stock',
              () => commandesClientApi.decisionStock(dialogue.commande.id, decision),
              decision === 'perte' ? T.succes.perte : T.succes.remettre_en_stock,
            )
          }
        />
      ) : null}
    </div>
  );
}
