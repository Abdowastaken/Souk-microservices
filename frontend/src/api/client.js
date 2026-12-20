import axios from 'axios';

/**
 * Seule couche autorisée à configurer le transport HTTP.
 * Toutes les URL sont relatives à /api, résolu par la gateway Nginx.
 */

const BASE_API = import.meta.env.VITE_API_URL?.replace(/\/$/, '') ?? '/api';

export const CLE_JETON = 'souk.jeton';
export const EVENEMENT_DECONNEXION = 'souk:deconnexion';

export class ErreurApi extends Error {
  constructor(message, statut, code, details) {
    super(message);
    this.name = 'ErreurApi';
    this.statut = statut;
    this.code = code;
    this.details = details;
  }
}

/** Erreurs de validation Laravel : { champ: [messages] } (422 uniquement). */
export function erreursDeValidation(erreur) {
  return erreur instanceof ErreurApi && erreur.statut === 422 && erreur.details && !Array.isArray(erreur.details)
    ? erreur.details
    : null;
}

export function messageErreur(erreur) {
  if (erreur instanceof ErreurApi) {
    // Seuls les détails d'un 422 sont des messages : ceux d'un 409 (stock
    // insuffisant, autre marchand…) sont des données, lues par l'écran.
    const validation = erreursDeValidation(erreur);
    const premierDetail = validation ? [Object.values(validation)[0]].flat()[0] : undefined;

    return premierDetail ? `${erreur.message} ${premierDetail}` : erreur.message;
  }

  if (erreur instanceof Error) {
    return erreur.message;
  }

  return 'Une erreur inattendue est survenue.';
}

export const clientApi = axios.create({
  baseURL: BASE_API,
  headers: { Accept: 'application/json' },
  timeout: 20_000,
});

clientApi.interceptors.request.use((configuration) => {
  const jeton = localStorage.getItem(CLE_JETON);

  if (jeton) {
    configuration.headers.Authorization = `Bearer ${jeton}`;
  }

  return configuration;
});

clientApi.interceptors.response.use(
  (reponse) => reponse,
  (erreur) => {
    if (axios.isAxiosError(erreur)) {
      const statut = erreur.response?.status ?? 0;
      const corps = erreur.response?.data ?? {};

      if (statut === 401 && localStorage.getItem(CLE_JETON)) {
        localStorage.removeItem(CLE_JETON);
        window.dispatchEvent(new Event(EVENEMENT_DECONNEXION));
      }

      throw new ErreurApi(
        corps.erreur ?? (statut ? `Erreur HTTP ${statut}` : 'Service injoignable'),
        statut,
        corps.code,
        corps.details,
      );
    }

    throw erreur;
  },
);
