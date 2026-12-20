import { useState } from 'react';
import { AlertTriangle, CheckCircle2, Clock3, PackageCheck, Truck, XCircle } from 'lucide-react';
import { livraisonApi } from '../../api/livraisonApi';
import { marcheApi } from '../../api/marcheApi';
import { useAuth } from '../../context/AuthContext';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import { LIBELLES_VEHICULE, formaterDate, formaterMontant } from '../../i18n/libelles';
import { TEXTES_LIVREUR, TITRES_ESPACE } from '../../i18n/textes';
import {
  Alerte,
  Card,
  Carte,
  Champ,
  Chargement,
  EnTetePage,
  EtatVide,
  Onglets,
  Skeleton,
  StatCard,
} from '../../components/ui';
import {
  BadgeStatutLivraison,
  SuiviLivraison,
} from '../../components/SuiviLivraison';
import {
  classesBoutonDanger,
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesChamp,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

const T = TEXTES_LIVREUR;

const APPARENCE = {
  en_attente: { icone: Clock3, classes: 'bg-safran-50 text-safran-800 ring-safran-200', etape: 1 },
  valide: { icone: CheckCircle2, classes: 'bg-souk-50 text-souk-800 ring-souk-200', etape: 2 },
  refuse: { icone: XCircle, classes: 'bg-tomate-50 text-tomate-700 ring-tomate-200', etape: 2 },
};

const ONGLETS = [
  { cle: 'disponibles', libelle: 'Disponibles' },
  { cle: 'missions', libelle: 'Mes livraisons' },
  { cle: 'historique', libelle: 'Historique' },
];

const STATUTS_ACTIFS = ['acceptee', 'en_cours'];
const STATUTS_TERMINES = ['livree', 'echec'];

function nomClient(livraison) {
  const nom = [livraison.client_prenom, livraison.client_nom]
    .filter(Boolean)
    .join(' ');

  return nom || `Client #${livraison.client_id}`;
}

function ModaleEchec({
  livraison,
  motif,
  setMotif,
  erreurMotif,
  onSubmit,
  onFermer,
  enCours,
  erreur,
}) {
  if (!livraison) {
    return null;
  }

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby="titre-echec-livraison"
      className="fixed inset-0 z-50 flex items-center justify-center bg-souk-900/60 p-4 backdrop-blur-sm"
    >
      <form
        onSubmit={onSubmit}
        className="w-full max-w-md space-y-4 rounded-xl border border-encre-200 bg-white p-5 shadow-xl"
      >
        <div>
          <h2
            id="titre-echec-livraison"
            className="font-display text-lg font-semibold text-souk-900"
          >
            Signaler un échec
          </h2>
          <p className="mt-1 text-sm text-encre-600">
            Livraison #{livraison.id} — commande #{livraison.commande_id}
          </p>
        </div>

        {erreur ? <Alerte>{erreur}</Alerte> : null}
        {erreurMotif ? <Alerte>{erreurMotif}</Alerte> : null}

        <Champ
          libelle="Motif de l’échec"
          aide="Précisez pourquoi la livraison n’a pas pu être remise (client absent, adresse introuvable…)."
        >
          <textarea
            rows={3}
            maxLength={255}
            required
            value={motif}
            onChange={(evenement) => setMotif(evenement.target.value)}
            className={classesChamp}
            placeholder="Décrivez le motif…"
          />
        </Champ>

        <div className="flex flex-wrap justify-end gap-2">
          <button
            type="button"
            onClick={onFermer}
            disabled={enCours}
            className={classesBoutonSecondaire}
          >
            Annuler
          </button>
          <button
            type="submit"
            disabled={enCours}
            className={classesBoutonDanger}
          >
            {enCours ? 'Signalement…' : 'Confirmer l’échec'}
          </button>
        </div>
      </form>
    </div>
  );
}

/**
 * Missions de livraison (branche feat/sprint2-livraison, SOUK-31) : missions
 * disponibles, accepter, démarrer, livrer, signaler un échec, SuiviLivraison.
 */
function MissionsLivreur() {
  const [actif, setActif] = useState('disponibles');
  const [selectionId, setSelectionId] = useState(null);
  const [echecCible, setEchecCible] = useState(null);
  const [motif, setMotif] = useState('');
  const [erreurMotif, setErreurMotif] = useState(null);
  const [message, setMessage] = useState(null);

  const disponiblesReq = useRequete('livraison-disponibles', () =>
    livraisonApi.disponibles(),
  );
  const missionsReq = useRequete('livraison-miennes', () =>
    livraisonApi.lister(),
  );
  const detailReq = useRequete(
    `livraison-detail-${selectionId ?? 'aucune'}`,
    () => (selectionId ? livraisonApi.parId(selectionId) : Promise.resolve(null)),
  );

  const accepter = useAction((id) => livraisonApi.accepter(id));
  const demarrer = useAction((id) => livraisonApi.demarrer(id));
  const livrer = useAction((id) => livraisonApi.livrer(id));
  const echec = useAction((id, texte) => livraisonApi.signalerEchec(id, texte));

  const disponibles = disponiblesReq.donnees ?? [];
  const toutes = missionsReq.donnees ?? [];
  const mesLivraisons = toutes.filter((livraison) =>
    STATUTS_ACTIFS.includes(livraison.statut),
  );
  const historique = toutes.filter((livraison) =>
    STATUTS_TERMINES.includes(livraison.statut),
  );
  const livrees = historique.filter((livraison) => livraison.statut === 'livree');
  const echouees = historique.filter((livraison) => livraison.statut === 'echec');

  const detail =
    detailReq.donnees &&
    selectionId !== null &&
    String(detailReq.donnees.id) === String(selectionId)
      ? detailReq.donnees
      : null;

  const erreurAction = accepter.erreur ?? demarrer.erreur ?? livrer.erreur;

  function rafraichir() {
    disponiblesReq.recharger();
    missionsReq.recharger();
    detailReq.recharger();
  }

  function reinitialiserActions() {
    accepter.reinitialiser();
    demarrer.reinitialiser();
    livrer.reinitialiser();
    echec.reinitialiser();
  }

  function ouvrirDetail(livraison) {
    setSelectionId(livraison.id);
    setMessage(null);
    reinitialiserActions();
  }

  function ouvrirEchec(livraison) {
    setEchecCible(livraison);
    setMotif('');
    setErreurMotif(null);
    setMessage(null);
    echec.reinitialiser();
  }

  function fermerEchec() {
    setEchecCible(null);
    setMotif('');
    setErreurMotif(null);
    echec.reinitialiser();
  }

  async function lancer(action, id, libelleSucces) {
    setMessage(null);
    action.reinitialiser();

    const resultat = await action.executer(id);

    if (resultat) {
      setMessage(libelleSucces(resultat));
      setSelectionId(resultat.id);
      rafraichir();
    }

    return resultat;
  }

  async function soumettreEchec(evenement) {
    evenement.preventDefault();

    if (!echecCible) {
      return;
    }

    const texte = motif.trim();

    if (!texte) {
      setErreurMotif('Le motif de l’échec est obligatoire.');
      return;
    }

    setErreurMotif(null);
    echec.reinitialiser();

    const resultat = await echec.executer(echecCible.id, texte);

    if (resultat) {
      setMessage(`Échec signalé pour la livraison #${resultat.id}.`);
      setSelectionId(resultat.id);
      setEchecCible(null);
      setMotif('');
      setErreurMotif(null);
      rafraichir();
    }
  }

  function actionsTransition(livraison) {
    return (
      <>
        {livraison.statut === 'a_affecter' ? (
          <button
            type="button"
            onClick={() =>
              void lancer(
                accepter,
                livraison.id,
                (resultat) => `Livraison #${resultat.id} acceptée.`,
              )
            }
            disabled={accepter.enCours}
            className={classesBoutonPrimaire}
          >
            Accepter
          </button>
        ) : null}

        {livraison.statut === 'acceptee' ? (
          <button
            type="button"
            onClick={() =>
              void lancer(
                demarrer,
                livraison.id,
                (resultat) => `Livraison #${resultat.id} démarrée.`,
              )
            }
            disabled={demarrer.enCours}
            className={classesBoutonPrimaire}
          >
            Démarrer
          </button>
        ) : null}

        {livraison.statut === 'en_cours' ? (
          <button
            type="button"
            onClick={() =>
              void lancer(
                livrer,
                livraison.id,
                (resultat) => `Livraison #${resultat.id} marquée livrée.`,
              )
            }
            disabled={livrer.enCours}
            className={classesBoutonPrimaire}
          >
            Marquer livrée
          </button>
        ) : null}

        {['acceptee', 'en_cours'].includes(livraison.statut) ? (
          <button
            type="button"
            onClick={() => ouvrirEchec(livraison)}
            className={classesBoutonDanger}
          >
            Signaler un échec
          </button>
        ) : null}
      </>
    );
  }

  function tableauLivraisons(lignes, colonneStatut = false, colonneFinale = null) {
    return (
      <div className="overflow-x-auto">
        <table className={classesTableau}>
          <thead>
            <tr>
              <th className={classesTh}>Commande</th>
              <th className={classesTh}>Client</th>
              <th className={classesTh}>Adresse</th>
              {colonneStatut ? <th className={classesTh}>Statut</th> : null}
              {colonneFinale ? (
                <th className={classesTh}>{colonneFinale.titre}</th>
              ) : null}
              <th className={classesTh}>Montant</th>
              <th className={classesTh}>Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-encre-100">
            {lignes.map((livraison) => (
              <tr key={livraison.id}>
                <td className={classesTd}>
                  <span className="font-medium text-encre-900">
                    #{livraison.commande_id}
                  </span>
                  <span className="block text-xs text-encre-500">
                    Mission #{livraison.id}
                  </span>
                </td>
                <td className={classesTd}>
                  <span className="block text-encre-800">
                    {nomClient(livraison)}
                  </span>
                  <span className="block text-xs text-encre-500">
                    {livraison.telephone_client}
                  </span>
                </td>
                <td className={classesTd}>
                  <span className="block text-encre-800">
                    {livraison.adresse}
                  </span>
                  <span className="block text-xs text-encre-500">
                    {livraison.ville}
                  </span>
                </td>
                {colonneStatut ? (
                  <td className={classesTd}>
                    <BadgeStatutLivraison statut={livraison.statut} />
                  </td>
                ) : null}
                {colonneFinale ? (
                  <td className={classesTd}>
                    {colonneFinale.rendu(livraison)}
                  </td>
                ) : null}
                <td className={classesTd}>
                  {formaterMontant(livraison.montant_total)} DH
                </td>
                <td className={classesTd}>
                  <div className="flex flex-wrap gap-2">
                    <button
                      type="button"
                      onClick={() => ouvrirDetail(livraison)}
                      className={classesBoutonSecondaire}
                    >
                      Détails
                    </button>
                    {actionsTransition(livraison)}
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    );
  }

  return (
    <div className="space-y-5">
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard
          libelle="Disponibles"
          valeur={disponibles.length}
          icone={Truck}
          ton="agrume"
          aide="Missions à accepter"
          chargement={disponiblesReq.chargement && !disponiblesReq.donnees}
        />
        <StatCard
          libelle="Mes livraisons"
          valeur={mesLivraisons.length}
          icone={PackageCheck}
          ton="ardoise"
          aide="Acceptées ou en cours"
          chargement={missionsReq.chargement && !missionsReq.donnees}
        />
        <StatCard
          libelle="Livrées"
          valeur={livrees.length}
          icone={CheckCircle2}
          ton="souk"
          aide="Missions clôturées"
          chargement={missionsReq.chargement && !missionsReq.donnees}
        />
        <StatCard
          libelle="Échecs"
          valeur={echouees.length}
          icone={AlertTriangle}
          ton="tomate"
          aide="Missions en échec"
          chargement={missionsReq.chargement && !missionsReq.donnees}
        />
      </div>

      <Onglets onglets={ONGLETS} actif={actif} onChange={setActif} />

      {message ? <Alerte ton="succes">{message}</Alerte> : null}
      {erreurAction ? <Alerte>{erreurAction}</Alerte> : null}

      {actif === 'disponibles' ? (
        <Carte
          titre="Missions disponibles"
          description="Commandes prêtes à être livrées, en attente d’un livreur."
          actions={
            <button
              type="button"
              onClick={disponiblesReq.recharger}
              className={classesBoutonSecondaire}
            >
              Actualiser
            </button>
          }
        >
          {disponiblesReq.erreur ? <Alerte>{disponiblesReq.erreur}</Alerte> : null}
          {disponiblesReq.chargement && disponibles.length === 0 ? (
            <Chargement message="Chargement des missions disponibles…" />
          ) : null}
          {!disponiblesReq.chargement &&
          !disponiblesReq.erreur &&
          disponibles.length === 0 ? (
            <EtatVide>Aucune mission disponible pour le moment.</EtatVide>
          ) : null}
          {disponibles.length > 0
            ? tableauLivraisons(disponibles, false, {
                titre: 'Date souhaitée',
                rendu: (livraison) => formaterDate(livraison.date_souhaitee),
              })
            : null}
        </Carte>
      ) : null}

      {actif === 'missions' ? (
        <Carte
          titre="Mes livraisons"
          description="Missions acceptées et tournées en cours."
          actions={
            <button
              type="button"
              onClick={missionsReq.recharger}
              className={classesBoutonSecondaire}
            >
              Actualiser
            </button>
          }
        >
          {missionsReq.erreur ? <Alerte>{missionsReq.erreur}</Alerte> : null}
          {missionsReq.chargement && mesLivraisons.length === 0 ? (
            <Chargement message="Chargement de vos livraisons…" />
          ) : null}
          {!missionsReq.chargement &&
          !missionsReq.erreur &&
          mesLivraisons.length === 0 ? (
            <EtatVide>
              Aucune livraison active. Acceptez une mission dans l’onglet
              Disponibles.
            </EtatVide>
          ) : null}
          {mesLivraisons.length > 0
            ? tableauLivraisons(mesLivraisons, true, {
                titre: 'Date souhaitée',
                rendu: (livraison) => formaterDate(livraison.date_souhaitee),
              })
            : null}
        </Carte>
      ) : null}

      {actif === 'historique' ? (
        <Carte
          titre="Historique"
          description="Livraisons terminées : livrées ou en échec."
          actions={
            <button
              type="button"
              onClick={missionsReq.recharger}
              className={classesBoutonSecondaire}
            >
              Actualiser
            </button>
          }
        >
          {missionsReq.erreur ? <Alerte>{missionsReq.erreur}</Alerte> : null}
          {missionsReq.chargement && historique.length === 0 ? (
            <Chargement message="Chargement de l’historique…" />
          ) : null}
          {!missionsReq.chargement &&
          !missionsReq.erreur &&
          historique.length === 0 ? (
            <EtatVide>Aucune livraison terminée pour le moment.</EtatVide>
          ) : null}
          {historique.length > 0
            ? tableauLivraisons(historique, true, {
                titre: 'Clôture / motif',
                rendu: (livraison) =>
                  livraison.statut === 'livree' ? (
                    formaterDate(livraison.date_reelle)
                  ) : (
                    <span className="text-encre-700">
                      {livraison.motif_echec ?? 'Échec signalé'}
                    </span>
                  ),
              })
            : null}
        </Carte>
      ) : null}

      {selectionId !== null ? (
        <div>
          {detailReq.erreur ? <Alerte>{detailReq.erreur}</Alerte> : null}
          {!detail && detailReq.chargement ? (
            <Chargement message="Chargement de la livraison…" />
          ) : null}
          {detail ? (
            <SuiviLivraison
              livraison={detail}
              actions={
                <>
                  {actionsTransition(detail)}
                  <button
                    type="button"
                    onClick={() => setSelectionId(null)}
                    className={classesBoutonSecondaire}
                  >
                    Fermer
                  </button>
                </>
              }
            />
          ) : null}
        </div>
      ) : null}

      <ModaleEchec
        livraison={echecCible}
        motif={motif}
        setMotif={setMotif}
        erreurMotif={erreurMotif}
        onSubmit={(evenement) => void soumettreEchec(evenement)}
        onFermer={fermerEchec}
        enCours={echec.enCours}
        erreur={echec.erreur}
      />
    </div>
  );
}

/**
 * Espace livreur : statut de validation (GET /auth/moi, main) puis missions de
 * livraison (branche feat/sprint2-livraison). Les missions ne sont proposées
 * qu'à un compte validé, comme l'annonce le statut affiché au-dessus.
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
                  <span className="sr-only">{atteinte ? ' : étape franchie' : ' : à venir'}</span>
                </p>
              </li>
            );
          })}
        </ol>
      </Card>

      {statut === 'valide' ? <MissionsLivreur /> : null}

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
