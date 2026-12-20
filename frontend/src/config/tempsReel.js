/**
 * Connexion au serveur WebSocket Reverb (protocole Pusher) exposé par la
 * gateway sous /ws. Hôte, port et schéma vides : ceux de la page.
 */

const env = import.meta.env;

export const REVERB = {
  cle: env.VITE_REVERB_APP_KEY || '',
  hote: env.VITE_REVERB_HOST || window.location.hostname,
  port: Number(env.VITE_REVERB_PORT || window.location.port || (window.location.protocol === 'https:' ? 443 : 80)),
  tls: (env.VITE_REVERB_SCHEME || window.location.protocol.replace(':', '')) === 'https',
  chemin: env.VITE_REVERB_PATH ?? '/ws',
};

/** Rôles disposant d'un canal privé (services/notifications config/souk.php). */
export const ROLES_TEMPS_REEL = ['client', 'livreur', 'marchand'];

/** Sondage de secours quand le WebSocket est coupé. */
export const SONDAGE_SECOURS_MS = 15_000;

/** Envoi de la position du livreur (le serveur limite à 12 par minute). */
export const INTERVALLE_POSITION_MS = 10_000;
