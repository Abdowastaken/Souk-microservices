import { useCallback, useEffect, useRef, useState } from 'react';
import { AlertTriangle, Ban, CheckCircle2, MapPin, PackageCheck, Phone, Radio, TriangleAlert } from 'lucide-react';
import { livraisonApi } from '../../api/livraisonApi';
import { messageErreur } from '../../api/client';
import { ItineraireCarte } from '../../components/carte/ItineraireCarte';
import { PopupOffre } from '../../components/livraison/PopupOffre';
import { BadgeStatutLivraison, SuiviLivraison } from '../../components/SuiviLivraison';
import { Alerte, Button, Card, EmptyState, Modal, Skeleton, Table, Textarea } from '../../components/ui';
import { INTERVALLE_POSITION_MS } from '../../config/tempsReel';
import { useToast } from '../../context/ToastContext';
import { decalageServeur, useCompteARebours } from '../../hooks/useCompteARebours';
import { useGeolocalisation } from '../../hooks/useGeolocalisation';
import { useRequete } from '../../hooks/useRequete';
import { formaterCompteARebours, formaterDH, formaterDateHeure, formaterDistance } from '../../i18n/libelles';
import { TEXTES_LIVREUR, TEXTES_UI } from '../../i18n/textes';
import { useEcouteTempsReel } from '../../realtime/TempsReelContext';

const T = TEXTES_LIVREUR;
const STATUTS_TERMINES = ['livree', 'echec', 'annulee'];
const HEURE = new Intl.DateTimeFormat('fr-MA', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

const MESSAGE_GPS = {
  non_securise: T.disponibilite.nonSecurise,
  non_supporte: T.disponibilite.nonSupporte,
  refusee: T.disponibilite.refusee,
  indisponible: T.disponibilite.indisponibleGps,
};

function point(latitude, longitude) {
  const lat = Number(latitude);
  const lon = Number(longitude);

  return latitude != null && longitude != null && Number.isFinite(lat) && Number.isFinite(lon) ? { latitude: lat, longitude: lon } : null;
}

/** Index de l'étape courante du stepper (aller au marché, récupérée, livraison, livrée). */
function indexEtape(etape) {
  if (etape === 'vers_marche') {
    return 0;
  }

  return etape === 'livree' ? 3 : 2;
}

function Stepper({ etape }) {
  const courant = indexEtape(etape);

  return (
    <ol className="grid grid-cols-4 gap-2" aria-label={T.course.titre}>
      {T.course.etapes.map((libelle, index) => {
        const franchie = index < courant;
        const enCours = index === courant;

        return (
          <li key={libelle} className="text-center" aria-current={enCours ? 'step' : undefined}>
            <div className={`h-1.5 rounded-full ${franchie ? 'bg-souk-500' : enCours ? 'bg-agrume-500' : 'bg-encre-200'}`} />
            <p className={`mt-2 text-xs font-semibold ${franchie || enCours ? 'text-encre-900' : 'text-encre-500'}`}>{libelle}</p>
          </li>
        );
      })}
    </ol>
  );
}

function Info({ libelle, children }) {
  return (
    <div>
      <dt className="text-xs font-medium uppercase tracking-wide text-encre-500">{libelle}</dt>
      <dd className="mt-0.5 font-medium text-encre-900">{children}</dd>
    </div>
  );
}

/** Interrupteur « Je suis disponible » et état du GPS. */
function Disponibilite({ disponible, enCourse, gps, activation, enCours, dernierEnvoi, onBasculer }) {
  const D = T.disponibilite;
  const bloque = !gps.utilisable || enCourse;

  return (
    <Card titre={D.titre}>
      <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div className="min-w-0">
          <p className="font-semibold text-encre-900">{D.interrupteur}</p>
          <p className="text-sm text-encre-600" aria-live="polite">
            {enCourse ? D.courseEnCours : activation ? D.recherchePosition : disponible ? D.actif : D.inactif}
          </p>
        </div>
        <button
          type="button"
          role="switch"
          aria-checked={disponible || activation}
          aria-label={D.interrupteur}
          disabled={bloque || enCours}
          onClick={onBasculer}
          className={`relative inline-flex h-10 w-[4.5rem] shrink-0 items-center rounded-full transition focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-souk-200 disabled:cursor-not-allowed disabled:opacity-50 motion-reduce:transition-none ${
            disponible || activation ? 'bg-souk-600' : 'bg-encre-300'
          }`}
        >
          <span
            aria-hidden="true"
            className={`inline-block h-8 w-8 rounded-full bg-white shadow transition motion-reduce:transition-none ${disponible || activation ? 'translate-x-9' : 'translate-x-1'}`}
          />
        </button>
      </div>

      {gps.erreur ? (
        <div className="mt-4">
          <Alerte ton={gps.erreur === 'indisponible' ? 'alerte' : 'danger'}>{MESSAGE_GPS[gps.erreur]}</Alerte>
        </div>
      ) : null}

      {disponible || enCourse ? (
        <div className="mt-4 space-y-2">
          <Alerte ton="info" titre={D.garderOuvert} />
          {dernierEnvoi ? (
            <p className="flex items-center gap-1.5 text-xs text-encre-600">
              <Radio aria-hidden="true" className="h-3.5 w-3.5 text-souk-700" />
              {D.derniereEnvoi(HEURE.format(dernierEnvoi.le))}
              {dernierEnvoi.precision ? ` · ${D.precision(formaterDistance(dernierEnvoi.precision))}` : ''}
            </p>
          ) : null}
        </div>
      ) : null}
    </Card>
  );
}

/** Bouton « Client injoignable » : désactivé jusqu'à la fin du délai renvoyé par le serveur. */
function BoutonInjoignable({ echeance, decalageMs, onClick }) {
  const restant = useCompteARebours(echeance, decalageMs);
  const attente = restant === null || restant > 0;

  return (
    <div className="flex flex-col gap-1">
      <Button variante="danger" icone={Ban} disabled={attente} onClick={onClick} className="min-h-12 w-full sm:w-auto">
        {T.course.injoignable}
      </Button>
      {attente && restant !== null ? (
        <p className="text-xs text-encre-600" aria-live="off">
          {T.course.injoignableDans(formaterCompteARebours(restant))}
        </p>
      ) : null}
    </div>
  );
}

function CourseEnCours({ donnees, position, vehicule, onChange }) {
  const { afficher } = useToast();
  const course = donnees.course;
  const decalage = donnees.decalage;
  const [action, setAction] = useState(null);
  const [confirmation, setConfirmation] = useState(false);
  const [probleme, setProbleme] = useState(false);
  const [motif, setMotif] = useState('');
  const [erreurMotif, setErreurMotif] = useState(null);
  const [erreur, setErreur] = useState(null);

  const etape = course.etape;
  const versMarche = etape === 'vers_marche';
  const cible = versMarche ? point(course.depart_latitude, course.depart_longitude) : point(course.destination_latitude, course.destination_longitude);
  const nomClient = [course.client_prenom, course.client_nom].filter(Boolean).join(' ');

  const executer = async (cle, appel, messageSucces) => {
    setAction(cle);
    setErreur(null);

    try {
      await appel();
      afficher(messageSucces, 'succes');
      setConfirmation(false);
      setProbleme(false);
      onChange();
    } catch (echec) {
      setErreur(messageErreur(echec));
      onChange();
    } finally {
      setAction(null);
    }
  };

  const signaler = (evenement) => {
    evenement.preventDefault();
    const texte = motif.trim();

    if (!texte) {
      setErreurMotif(T.echec.obligatoire);
      return;
    }

    setErreurMotif(null);
    void executer('echec', () => livraisonApi.signalerEchec(course.id, texte), T.echec.signale);
  };

  return (
    <Card titre={T.course.titre} description={T.course.numero(course.commande_id)} actions={<BadgeStatutLivraison statut={course.statut} />}>
      <div className="space-y-5">
        <Stepper etape={etape} />

        <p className="font-medium text-encre-900" aria-live="polite">
          {versMarche ? T.course.allerMarche(course.marche_nom) : etape === 'arrive' ? T.course.clientPrevenu : T.course.versClient}
        </p>

        {erreur ? <Alerte>{erreur}</Alerte> : null}

        {cible ? (
          <ItineraireCarte
            origine={position}
            destination={cible}
            vehicule={vehicule}
            cible={versMarche ? 'marche' : 'client'}
            libelleCible={versMarche ? course.marche_nom ?? T.course.marche : nomClient || T.course.client}
          />
        ) : null}

        <dl className="grid gap-4 rounded-2xl bg-kraft/40 p-4 sm:grid-cols-2">
          <Info libelle={T.course.client}>
            {nomClient || '—'}
            {course.telephone_client ? (
              <a
                href={`tel:${course.telephone_client}`}
                className="mt-1 flex min-h-11 items-center gap-2 font-semibold text-souk-700 underline-offset-4 hover:underline"
                aria-label={T.course.appeler(course.telephone_client)}
              >
                <Phone aria-hidden="true" className="h-4 w-4" />
                {course.telephone_client}
              </a>
            ) : null}
          </Info>
          <Info libelle={T.course.adresse}>
            <span className="flex items-start gap-1.5">
              <MapPin aria-hidden="true" className="mt-0.5 h-4 w-4 shrink-0 text-encre-500" />
              <span>{[course.adresse, course.ville].filter(Boolean).join(', ') || '—'}</span>
            </span>
          </Info>
          {course.note_client ? <Info libelle={T.course.note}>{course.note_client}</Info> : null}
          <Info libelle={T.course.marche}>{course.marche_nom ?? '—'}</Info>
          <Info libelle={T.course.frais}>{course.frais_livraison == null ? '—' : formaterDH(course.frais_livraison, 2)}</Info>
          <Info libelle={T.course.montant}>{course.montant_total == null ? '—' : formaterDH(course.montant_total, 2)}</Info>
        </dl>

        <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-start">
          {versMarche ? (
            <Button
              icone={PackageCheck}
              enCours={action === 'demarrer'}
              onClick={() => executer('demarrer', () => livraisonApi.demarrer(course.id), T.course.recuperee)}
              className="min-h-12 w-full text-base sm:w-auto"
            >
              {T.course.recuperer}
            </Button>
          ) : (
            <Button
              icone={CheckCircle2}
              enCours={action === 'livrer'}
              onClick={() => executer('livrer', () => livraisonApi.livrer(course.id), T.course.livree)}
              className="min-h-12 w-full text-base sm:w-auto"
            >
              {T.course.livrer}
            </Button>
          )}
          {etape === 'arrive' ? (
            <BoutonInjoignable echeance={course.annulation_client_absent_possible_le} decalageMs={decalage} onClick={() => setConfirmation(true)} />
          ) : null}
          <Button variante="secondaire" icone={TriangleAlert} onClick={() => setProbleme(true)} className="min-h-12 w-full sm:w-auto">
            {T.course.signaler}
          </Button>
        </div>

        <SuiviLivraison livraison={course} />
      </div>

      <Modal
        ouvert={confirmation}
        titre={T.course.injoignableTitre}
        description={T.course.injoignableTexte}
        onFermer={() => setConfirmation(false)}
        role="alertdialog"
        pied={
          <>
            <Button variante="secondaire" onClick={() => setConfirmation(false)} disabled={action === 'injoignable'}>
              {T.course.garder}
            </Button>
            <Button
              variante="danger"
              icone={AlertTriangle}
              enCours={action === 'injoignable'}
              onClick={() => executer('injoignable', () => livraisonApi.annulerClientAbsent(course.id), T.course.injoignableAnnulee)}
            >
              {T.course.injoignableConfirmer}
            </Button>
          </>
        }
      >
        {erreur ? <Alerte>{erreur}</Alerte> : null}
      </Modal>

      <Modal ouvert={probleme} titre={T.echec.titre} description={T.echec.description(course.commande_id)} onFermer={() => setProbleme(false)}>
        <form onSubmit={signaler} className="space-y-4">
          {erreur ? <Alerte>{erreur}</Alerte> : null}
          <Textarea
            libelle={T.echec.motif}
            aide={T.echec.aide}
            erreur={erreurMotif}
            required
            rows={3}
            maxLength={255}
            value={motif}
            onChange={(evenement) => setMotif(evenement.target.value)}
          />
          <div className="flex justify-end">
            <Button type="submit" variante="danger" enCours={action === 'echec'}>
              {T.echec.confirmer}
            </Button>
          </div>
        </form>
      </Modal>
    </Card>
  );
}

function Historique({ requete }) {
  const H = T.historique;
  const terminees = (requete.donnees ?? []).filter((livraison) => STATUTS_TERMINES.includes(livraison.statut)).slice(0, 10);

  return (
    <Card titre={H.titre}>
      {requete.erreur ? <Alerte action={<Button variante="secondaire" onClick={requete.recharger}>{TEXTES_UI.reessayer}</Button>}>{requete.erreur}</Alerte> : null}
      {requete.chargement && !requete.donnees ? (
        <div className="space-y-2">
          <Skeleton className="h-10 w-full" />
          <Skeleton className="h-10 w-full" />
        </div>
      ) : null}
      {requete.donnees ? (
        <Table
          legende={H.titre}
          vide={H.vide}
          lignes={terminees}
          colonnes={[
            { cle: 'commande', libelle: H.commande, rendu: (livraison) => `n° ${livraison.commande_id}` },
            { cle: 'statut', libelle: H.statut, rendu: (livraison) => <BadgeStatutLivraison statut={livraison.statut} /> },
            { cle: 'date', libelle: H.date, rendu: (livraison) => formaterDateHeure(livraison.updated_at) },
            { cle: 'motif', libelle: H.motif, rendu: (livraison) => livraison.motif_echec ?? '—' },
          ]}
        />
      ) : null}
    </Card>
  );
}

/**
 * Espace d'un livreur VALIDÉ : disponibilité (GPS), offre de course en popup,
 * course en cours avec itinéraire et historique. Tout vient du service
 * livraison ; les étapes arrivent en temps réel (service notifications).
 */
export function EspaceLivraison({ vehicule }) {
  const { afficher } = useToast();
  const dispo = useRequete('livreur-disponibilite', (signal) => livraisonApi.disponibilite(signal));
  const offre = useRequete('livreur-offre', (signal) =>
    livraisonApi.offreEnCours(signal).then((reponse) => ({ ...reponse, decalage: decalageServeur(reponse.maintenant) })),
  );
  const course = useRequete('livreur-course', (signal) =>
    livraisonApi.courseEnCours(signal).then((reponse) => ({ ...reponse, decalage: decalageServeur(reponse.maintenant) })),
  );
  const historique = useRequete('livreur-historique', (signal) => livraisonApi.lister({}, signal));

  const [activation, setActivation] = useState(false);
  const [bascule, setBascule] = useState(false);
  const [reponseOffre, setReponseOffre] = useState(false);
  const [dernierEnvoi, setDernierEnvoi] = useState(null);

  const disponible = Boolean(dispo.donnees?.disponibilite?.disponible);
  const courseActive = course.donnees?.course ?? null;
  const enService = disponible || Boolean(courseActive);
  const gps = useGeolocalisation(enService || activation);

  const { recharger: rechargerDispo } = dispo;
  const { recharger: rechargerOffre } = offre;
  const { recharger: rechargerCourse } = course;
  const { recharger: rechargerHistorique } = historique;

  const toutRecharger = useCallback(() => {
    rechargerDispo();
    rechargerOffre();
    rechargerCourse();
    rechargerHistorique();
  }, [rechargerDispo, rechargerOffre, rechargerCourse, rechargerHistorique]);

  useEcouteTempsReel({
    surNotification: (notification) => {
      if (notification.type?.startsWith('offre.')) {
        rechargerOffre();
      }

      if (notification.type === 'course.annulee') {
        toutRecharger();
      }
    },
    surResynchronisation: toutRecharger,
  });

  // Activation : la disponibilité est envoyée avec la première position reçue.
  const position = gps.position;

  useEffect(() => {
    if (!activation || !position) {
      return;
    }

    setActivation(false);
    setBascule(true);
    livraisonApi
      .changerDisponibilite(true, position)
      .then(() => {
        afficher(T.disponibilite.activee, 'succes');
        setDernierEnvoi({ le: Date.now(), precision: position.precision_m });
      })
      .catch((echec) => afficher(messageErreur(echec), 'danger'))
      .finally(() => {
        setBascule(false);
        rechargerDispo();
        rechargerOffre();
      });
  }, [activation, position, afficher, rechargerDispo, rechargerOffre]);

  useEffect(() => {
    if (activation && !gps.utilisable) {
      setActivation(false);
    }
  }, [activation, gps.utilisable]);

  // Envoi de la position toutes les 10 s tant que le livreur est disponible ou en course.
  const dernierePosition = useRef(position);
  dernierePosition.current = position;
  const etapeCourante = useRef(courseActive?.etape);
  etapeCourante.current = courseActive?.etape;

  useEffect(() => {
    if (!enService) {
      return undefined;
    }

    const envoyer = async () => {
      const actuelle = dernierePosition.current;

      if (!actuelle || document.visibilityState === 'hidden') {
        return;
      }

      try {
        const reponse = await livraisonApi.envoyerPosition(actuelle);
        setDernierEnvoi({ le: Date.now(), precision: actuelle.precision_m });

        if (reponse?.etape && etapeCourante.current && reponse.etape !== etapeCourante.current) {
          rechargerCourse();
        }
      } catch {
        // Refus ponctuel (limite de débit, course terminée) : l'envoi suivant réessaiera.
      }
    };

    const premier = window.setTimeout(envoyer, 1500);
    const minuteur = window.setInterval(envoyer, INTERVALLE_POSITION_MS);

    return () => {
      window.clearTimeout(premier);
      window.clearInterval(minuteur);
    };
  }, [enService, rechargerCourse]);

  const basculer = async () => {
    if (disponible) {
      setBascule(true);

      try {
        await livraisonApi.changerDisponibilite(false);
        afficher(T.disponibilite.desactivee, 'succes');
      } catch (echec) {
        afficher(messageErreur(echec), 'danger');
      } finally {
        setBascule(false);
        rechargerDispo();
      }

      return;
    }

    setActivation(true);
  };

  const offreCourante = !courseActive ? offre.donnees?.offre ?? null : null;

  const accepter = async (cible) => {
    setReponseOffre(true);

    try {
      await livraisonApi.accepterOffre(cible.id);
      afficher(T.offre.acceptee, 'succes');
    } catch (echec) {
      afficher(messageErreur(echec), 'danger');
    } finally {
      setReponseOffre(false);
      toutRecharger();
    }
  };

  const refuser = async (cible) => {
    setReponseOffre(true);

    try {
      await livraisonApi.refuserOffre(cible.id);
      afficher(T.offre.refusee, 'info');
    } catch (echec) {
      afficher(messageErreur(echec), 'danger');
    } finally {
      setReponseOffre(false);
      rechargerOffre();
    }
  };

  const expiree = useCallback(() => {
    afficher(T.offre.expiree, 'alerte');
    rechargerOffre();
  }, [afficher, rechargerOffre]);

  const chargementInitial = (dispo.chargement && !dispo.donnees) || (course.chargement && !course.donnees);

  return (
    <div className="space-y-6">
      {dispo.erreur ? <Alerte>{dispo.erreur}</Alerte> : null}

      {chargementInitial ? (
        <Skeleton className="h-32 w-full" />
      ) : (
        <Disponibilite
          disponible={disponible}
          enCourse={Boolean(courseActive)}
          gps={gps}
          activation={activation}
          enCours={bascule}
          dernierEnvoi={dernierEnvoi}
          onBasculer={basculer}
        />
      )}

      {course.erreur ? <Alerte>{course.erreur}</Alerte> : null}

      {courseActive ? (
        <CourseEnCours donnees={course.donnees} position={gps.position} vehicule={vehicule} onChange={toutRecharger} />
      ) : !chargementInitial ? (
        <Card>
          <EmptyState titre={T.course.aucune} description={T.course.aucuneAide} compact />
        </Card>
      ) : null}

      <Historique requete={historique} />

      <PopupOffre
        offre={offreCourante}
        decalageMs={offre.donnees?.decalage ?? 0}
        enCours={reponseOffre}
        onAccepter={accepter}
        onRefuser={refuser}
        onExpiree={expiree}
      />
    </div>
  );
}
