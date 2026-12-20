/**
 * Réglages de la cartographie (Leaflet + OpenStreetMap) et des itinéraires
 * (OSRM route/v1). Ce ne sont pas des données : URL de services, règles de
 * rafraîchissement et cadrage par défaut quand aucune position n'est connue.
 */

const env = import.meta.env;

export const TUILES_URL = env.VITE_TUILES_URL || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

/** Attribution exigée par OpenStreetMap : toujours visible sur la carte. */
export const ATTRIBUTION_OSM = '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

export const OSRM_URL = (env.VITE_OSRM_URL || 'https://router.project-osrm.org').replace(/\/$/, '');

/** Profil servi par l'instance OSRM (le serveur de démonstration : driving). */
export const OSRM_PROFIL = env.VITE_OSRM_PROFIL || 'driving';

/** Profil OSRM adapté à chaque véhicule de livreur (velo, moto). */
export const PROFIL_PAR_VEHICULE = { velo: 'cycling', moto: 'driving' };

/** Mode Google Maps équivalent, pour le lien de secours. */
export const MODE_GOOGLE_PAR_VEHICULE = { velo: 'bicycling', moto: 'driving' };

/** Recalcul d'un itinéraire : au plus toutes les 30 s, ou après 100 m parcourus. */
export const RECALCUL_ITINERAIRE_MS = 30_000;
export const RECALCUL_ITINERAIRE_M = 100;

/**
 * Cadre affiché quand aucune position n'est connue : le Maroc, comme la
 * validation serveur des destinations (services/commandes config/livraison.php,
 * cadre_maroc). [[sud, ouest], [nord, est]].
 */
export const CADRE_PAR_DEFAUT = [
  [Number(env.VITE_CADRE_SUD ?? 20.5), Number(env.VITE_CADRE_OUEST ?? -17.3)],
  [Number(env.VITE_CADRE_NORD ?? 36.1), Number(env.VITE_CADRE_EST ?? -0.9)],
];

/** Zoom d'une carte centrée sur un marché (vue de quartier). */
export const ZOOM_QUARTIER = 15;

/** Bornes des coordonnées acceptées par l'API. */
export const BORNES = { latitude: [-90, 90], longitude: [-180, 180] };
