import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { notificationsApi } from '../api/notificationsApi';
import { REVERB, ROLES_TEMPS_REEL, SONDAGE_SECOURS_MS } from '../config/tempsReel';
import { useAuth } from '../context/AuthContext';

/**
 * Temps réel (service notifications, Laravel Reverb via laravel-echo et
 * pusher-js) : un seul abonnement, au canal privé de l'utilisateur
 * (private-client.{id}, private-livreur.{id} ou private-marchand.{id}),
 * signé par POST /api/notifications/broadcasting/auth avec le JWT.
 *
 * - Reconnexion automatique (pusher-js) ; après chaque reconnexion, la liste
 *   REST est relue : les notifications manquées sont redistribuées et les
 *   écrans relisent leur état (surResynchronisation).
 * - WebSocket coupé : sondage de secours toutes les 15 s.
 * - Toute notification vient du serveur ; rien n'est fabriqué ici.
 */

const Contexte = createContext(null);

const ETAT_PAR_PUSHER = {
  initialized: 'connexion',
  connecting: 'connexion',
  connected: 'connecte',
  unavailable: 'hors_ligne',
  failed: 'hors_ligne',
  disconnected: 'hors_ligne',
};

export function TempsReelProvider({ children }) {
  const { utilisateur } = useAuth();
  const role = utilisateur?.role;
  const id = utilisateur?.id;
  const actif = Boolean(id && ROLES_TEMPS_REEL.includes(role) && REVERB.cle);

  const [etat, setEtat] = useState('hors_ligne');
  const [nonLues, setNonLues] = useState(0);
  const abonnes = useRef(new Set());
  const vues = useRef(new Set());
  const amorce = useRef(false);

  const distribuer = useCallback((notification) => {
    if (!notification?.id || vues.current.has(notification.id)) {
      return;
    }

    vues.current.add(notification.id);

    if (!notification.lue) {
      setNonLues((valeur) => valeur + 1);
    }

    abonnes.current.forEach((abonne) => abonne.surNotification?.(notification));
  }, []);

  /**
   * Relit la première page et le compteur. Au premier passage, les
   * notifications existantes sont seulement marquées « vues » : elles ne
   * déclenchent ni toast ni popup. Ensuite, toute notification inconnue est
   * redistribuée (manquée pendant une coupure), de la plus ancienne à la plus récente.
   */
  const resynchroniser = useCallback(async () => {
    try {
      const [page, compte] = await Promise.all([notificationsApi.lister({ parPage: 20 }), notificationsApi.compteNonLues()]);
      const recues = page.data ?? [];

      if (!amorce.current) {
        recues.forEach((notification) => vues.current.add(notification.id));
        amorce.current = true;
      } else {
        [...recues].reverse().forEach((notification) => {
          if (!vues.current.has(notification.id)) {
            vues.current.add(notification.id);
            abonnes.current.forEach((abonne) => abonne.surNotification?.(notification));
          }
        });
      }

      setNonLues(compte);
      abonnes.current.forEach((abonne) => abonne.surResynchronisation?.());
    } catch {
      // Service notifications injoignable : le prochain sondage réessaiera.
    }
  }, []);

  useEffect(() => {
    if (!actif) {
      return undefined;
    }

    vues.current = new Set();
    amorce.current = false;
    void resynchroniser();

    const echo = new Echo({
      broadcaster: 'reverb',
      Pusher,
      key: REVERB.cle,
      wsHost: REVERB.hote,
      wsPort: REVERB.port,
      wssPort: REVERB.port,
      wsPath: REVERB.chemin,
      forceTLS: REVERB.tls,
      enabledTransports: ['ws', 'wss'],
      disableStats: true,
      withoutInterceptors: true,
      channelAuthorization: {
        customHandler: ({ socketId, channelName }, rappel) => {
          notificationsApi
            .autoriserCanal(socketId, channelName)
            .then((signature) => rappel(null, signature))
            .catch((erreur) => rappel(erreur, null));
        },
      },
    });

    const connexion = echo.connector.pusher.connection;
    let dejaConnecte = false;

    const changement = ({ current }) => {
      setEtat(ETAT_PAR_PUSHER[current] ?? 'hors_ligne');

      if (current === 'connected') {
        // Une reconnexion peut avoir manqué des messages : relecture.
        if (dejaConnecte) {
          void resynchroniser();
        }
        dejaConnecte = true;
      }
    };

    connexion.bind('state_change', changement);
    setEtat(ETAT_PAR_PUSHER[connexion.state] ?? 'connexion');

    echo
      .private(`${role}.${id}`)
      .listen('.notification', distribuer)
      .error(() => setEtat('hors_ligne'));

    return () => {
      connexion.unbind('state_change', changement);
      echo.disconnect();
      setEtat('hors_ligne');
    };
  }, [actif, role, id, distribuer, resynchroniser]);

  // Sondage de secours tant que le WebSocket n'est pas connecté, et relecture
  // au retour sur l'onglet.
  useEffect(() => {
    if (!actif) {
      return undefined;
    }

    const minuteur = etat === 'connecte'
      ? null
      : window.setInterval(() => {
          if (document.visibilityState === 'visible') {
            void resynchroniser();
          }
        }, SONDAGE_SECOURS_MS);

    const visible = () => {
      if (document.visibilityState === 'visible') {
        void resynchroniser();
      }
    };
    document.addEventListener('visibilitychange', visible);

    return () => {
      if (minuteur) {
        window.clearInterval(minuteur);
      }
      document.removeEventListener('visibilitychange', visible);
    };
  }, [actif, etat, resynchroniser]);

  const abonner = useCallback((abonne) => {
    abonnes.current.add(abonne);

    return () => {
      abonnes.current.delete(abonne);
    };
  }, []);

  const valeur = useMemo(
    () => ({ actif, etat, nonLues, setNonLues, resynchroniser, abonner }),
    [actif, etat, nonLues, resynchroniser, abonner],
  );

  return <Contexte.Provider value={valeur}>{children}</Contexte.Provider>;
}

export function useTempsReel() {
  const contexte = useContext(Contexte);

  if (!contexte) {
    throw new Error('useTempsReel doit être utilisé dans un TempsReelProvider.');
  }

  return contexte;
}

/**
 * Écoute les notifications temps réel (et la relecture après reconnexion)
 * sans réabonner à chaque rendu : les rappels courants sont lus par référence.
 */
export function useEcouteTempsReel({ surNotification, surResynchronisation } = {}) {
  const { abonner } = useTempsReel();
  const rappels = useRef({ surNotification, surResynchronisation });
  rappels.current = { surNotification, surResynchronisation };

  useEffect(
    () =>
      abonner({
        surNotification: (notification) => rappels.current.surNotification?.(notification),
        surResynchronisation: () => rappels.current.surResynchronisation?.(),
      }),
    [abonner],
  );
}
