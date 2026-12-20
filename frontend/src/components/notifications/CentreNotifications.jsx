import { useCallback, useEffect, useId, useRef, useState } from 'react';
import { Bell, CheckCheck, Volume2, VolumeX } from 'lucide-react';
import { messageErreur } from '../../api/client';
import { notificationsApi } from '../../api/notificationsApi';
import { formaterDateHeure } from '../../i18n/libelles';
import { TEXTES_TEMPS_REEL } from '../../i18n/textes';
import { useEcouteTempsReel, useTempsReel } from '../../realtime/TempsReelContext';
import { activerSon, sonActive } from '../../realtime/signalSonore';
import { Alerte, Button, EmptyState, Skeleton } from '../ui';

const T = TEXTES_TEMPS_REEL;
const PAR_PAGE = 10;

const PASTILLE_ETAT = {
  connecte: 'bg-souk-500',
  connexion: 'bg-safran-500',
  hors_ligne: 'bg-encre-300',
};

/**
 * Cloche de la barre supérieure : compteur de non lues, état du temps réel,
 * liste paginée des notifications (service notifications), marquage lu.
 */
export function CentreNotifications() {
  const { etat, nonLues, setNonLues } = useTempsReel();
  const [ouvert, setOuvert] = useState(false);
  const [liste, setListe] = useState({ elements: [], page: 0, dernierePage: 1, chargement: false, erreur: null });
  const [son, setSon] = useState(sonActive);
  const conteneur = useRef(null);
  const bouton = useRef(null);
  const idPanneau = useId();

  const charger = useCallback(async (page) => {
    setListe((precedent) => ({ ...precedent, chargement: true, erreur: null }));

    try {
      const reponse = await notificationsApi.lister({ page, parPage: PAR_PAGE });
      setListe((precedent) => {
        const deja = page === 1 ? [] : precedent.elements;
        const ids = new Set(deja.map((element) => element.id));

        return {
          elements: [...deja, ...(reponse.data ?? []).filter((element) => !ids.has(element.id))],
          page,
          dernierePage: reponse.meta?.last_page ?? page,
          chargement: false,
          erreur: null,
        };
      });
    } catch (erreur) {
      setListe((precedent) => ({ ...precedent, chargement: false, erreur: messageErreur(erreur) }));
    }
  }, []);

  useEffect(() => {
    if (ouvert) {
      void charger(1);
    }
  }, [ouvert, charger]);

  useEcouteTempsReel({
    surNotification: (notification) => {
      if (ouvert) {
        setListe((precedent) =>
          precedent.elements.some((element) => element.id === notification.id)
            ? precedent
            : { ...precedent, elements: [notification, ...precedent.elements] },
        );
      }
    },
  });

  useEffect(() => {
    if (!ouvert) {
      return undefined;
    }

    const clic = (evenement) => {
      if (!conteneur.current?.contains(evenement.target)) {
        setOuvert(false);
      }
    };
    const touche = (evenement) => {
      if (evenement.key === 'Escape') {
        setOuvert(false);
        bouton.current?.focus();
      }
    };
    document.addEventListener('pointerdown', clic);
    document.addEventListener('keydown', touche);

    return () => {
      document.removeEventListener('pointerdown', clic);
      document.removeEventListener('keydown', touche);
    };
  }, [ouvert]);

  const marquerLue = async (notification) => {
    if (notification.lue) {
      return;
    }

    try {
      const maj = await notificationsApi.marquerLue(notification.id);
      setListe((precedent) => ({
        ...precedent,
        elements: precedent.elements.map((element) => (element.id === notification.id ? { ...element, ...maj, lue: true } : element)),
      }));
      setNonLues((valeur) => Math.max(0, valeur - 1));
    } catch (erreur) {
      setListe((precedent) => ({ ...precedent, erreur: messageErreur(erreur) }));
    }
  };

  const toutMarquer = async () => {
    try {
      await notificationsApi.marquerToutesLues();
      setListe((precedent) => ({ ...precedent, elements: precedent.elements.map((element) => ({ ...element, lue: true })) }));
      setNonLues(0);
    } catch (erreur) {
      setListe((precedent) => ({ ...precedent, erreur: messageErreur(erreur) }));
    }
  };

  const basculerSon = () => {
    activerSon(!son);
    setSon(!son);
  };

  return (
    <div ref={conteneur} className="relative">
      <button
        ref={bouton}
        type="button"
        onClick={() => setOuvert((valeur) => !valeur)}
        aria-expanded={ouvert}
        aria-controls={idPanneau}
        aria-label={T.bouton(nonLues)}
        title={T.etats[etat]}
        className="relative grid h-10 w-10 place-items-center rounded-xl text-encre-700 transition hover:bg-encre-100 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-souk-100"
      >
        <Bell aria-hidden="true" className="h-5 w-5" />
        {nonLues > 0 ? (
          <span aria-hidden="true" className="absolute -right-0.5 -top-0.5 min-w-5 rounded-full bg-tomate-600 px-1.5 text-center text-[11px] font-bold leading-5 text-white">
            {nonLues > 99 ? '99+' : nonLues}
          </span>
        ) : null}
        <span aria-hidden="true" className={`absolute bottom-1.5 right-1.5 h-2 w-2 rounded-full ring-2 ring-white ${PASTILLE_ETAT[etat] ?? PASTILLE_ETAT.hors_ligne}`} />
      </button>

      {ouvert ? (
        <div
          id={idPanneau}
          role="region"
          aria-label={T.notifications}
          className="fixed inset-x-2 top-16 z-[60] max-h-[75vh] animate-monter overflow-hidden rounded-2xl border border-encre-200/70 bg-white shadow-flottante sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-96"
        >
          <header className="flex items-center justify-between gap-2 border-b border-encre-100 px-4 py-3">
            <div>
              <h2 className="font-display text-base font-semibold text-encre-900">{T.notifications}</h2>
              <p className="flex items-center gap-1.5 text-xs text-encre-600">
                <span aria-hidden="true" className={`h-2 w-2 rounded-full ${PASTILLE_ETAT[etat] ?? PASTILLE_ETAT.hors_ligne}`} />
                {T.etats[etat]}
              </p>
            </div>
            <div className="flex items-center gap-1">
              <button
                type="button"
                onClick={basculerSon}
                aria-pressed={son}
                aria-label={T.son}
                title={T.sonAide}
                className="grid h-9 w-9 place-items-center rounded-lg text-encre-600 hover:bg-encre-100"
              >
                {son ? <Volume2 aria-hidden="true" className="h-4 w-4" /> : <VolumeX aria-hidden="true" className="h-4 w-4" />}
              </button>
              {nonLues > 0 ? (
                <Button variante="fantome" icone={CheckCheck} onClick={toutMarquer} className="text-xs">
                  {T.toutLu}
                </Button>
              ) : null}
            </div>
          </header>

          <div className="max-h-[calc(75vh-4.5rem)] overflow-y-auto">
            {liste.erreur ? (
              <div className="p-3">
                <Alerte>{liste.erreur}</Alerte>
              </div>
            ) : null}

            {liste.chargement && liste.elements.length === 0 ? (
              <div className="space-y-3 p-4">
                <Skeleton className="h-12 w-full" />
                <Skeleton className="h-12 w-full" />
              </div>
            ) : null}

            {!liste.chargement && !liste.erreur && liste.elements.length === 0 ? (
              <EmptyState titre={T.aucune} description={T.aucuneAide} compact />
            ) : null}

            <ul className="divide-y divide-encre-100">
              {liste.elements.map((notification) => (
                <li key={notification.id}>
                  <button
                    type="button"
                    onClick={() => marquerLue(notification)}
                    aria-label={notification.lue ? undefined : `${notification.titre}. ${T.marquerLue}`}
                    className={`flex w-full gap-3 px-4 py-3 text-left transition hover:bg-encre-50 ${notification.lue ? '' : 'bg-souk-50/60'}`}
                  >
                    <span
                      aria-hidden="true"
                      className={`mt-1.5 h-2 w-2 shrink-0 rounded-full ${notification.lue ? 'bg-transparent' : 'bg-souk-600'}`}
                    />
                    <span className="min-w-0 flex-1">
                      <span className="block text-sm font-semibold text-encre-900">{notification.titre}</span>
                      <span className="mt-0.5 block text-sm text-encre-700">{notification.corps}</span>
                      <span className="mt-1 block text-xs text-encre-500">
                        {formaterDateHeure(notification.cree_le)}
                        {notification.lue ? null : <span className="sr-only">, {T.nonLue}</span>}
                      </span>
                    </span>
                  </button>
                </li>
              ))}
            </ul>

            {liste.page < liste.dernierePage ? (
              <div className="p-3">
                <Button variante="secondaire" onClick={() => charger(liste.page + 1)} enCours={liste.chargement} className="w-full">
                  {T.plus}
                </Button>
              </div>
            ) : null}
          </div>
        </div>
      ) : null}
    </div>
  );
}
