import axios from 'axios';

/**
 * Seule couche autorisée à configurer le transport HTTP.
 * Toutes les URL sont relatives à /api, résolu par la gateway Nginx.
 */

const BASE_API = (import.meta.env.VITE_API_URL as string | undefined)?.replace(
  /\/$/,
  '',
) ?? '/api';

export const CLE_JETON = 'souk.jeton';
export const EVENEMENT_DECONNEXION = 'souk:deconnexion';

export interface CorpsErreur {
  erreur?: string;
  code?: string;
  details?: Record<string, string[]>;
}

export class ErreurApi extends Error {
  readonly statut: number;
  readonly code?: string;
  readonly details?: Record<string, string[]>;

  constructor(
    message: string,
    statut: number,
    code?: string,
    details?: Record<string, string[]>,
  ) {
    super(message);
    this.name = 'ErreurApi';
    this.statut = statut;
    this.code = code;
    this.details = details;
  }
}

export function messageErreur(erreur: unknown): string {
  if (erreur instanceof ErreurApi) {
    const premierDetail = erreur.details
      ? Object.values(erreur.details).flat()[0]
      : undefined;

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
  (erreur: unknown) => {
    if (axios.isAxiosError(erreur)) {
      const statut = erreur.response?.status ?? 0;
      const corps = (erreur.response?.data ?? {}) as CorpsErreur;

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
