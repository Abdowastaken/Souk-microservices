/**
 * Constantes partagées par les écrans de commande client (repris de b70cf22).
 * Les statuts sont ceux de commandes_client ; ce qui est possible pour une
 * commande vient toujours de `actions` renvoyé par l'API, jamais d'ici.
 */
import { LIBELLES_STATUT_COMMANDE_CLIENT } from '../../i18n/libelles';

export const TON_STATUT_COMMANDE_CLIENT = {
  en_attente: 'alerte',
  acceptee: 'info',
  refusee: 'danger',
  en_preparation: 'info',
  prete_a_recuperer: 'accent',
  prete_a_livrer: 'accent',
  en_livraison: 'info',
  livree: 'succes',
  retiree: 'succes',
  annulee: 'neutre',
};

/** Options du filtre de statut : [{ valeur, libelle }]. */
export const OPTIONS_STATUT_COMMANDE_CLIENT = Object.entries(LIBELLES_STATUT_COMMANDE_CLIENT).map(
  ([valeur, libelle]) => ({ valeur, libelle }),
);

/** Intervalle d'actualisation d'une commande pas encore terminée. */
export const ACTUALISATION_MS = 30_000;

/** Pas de saisie des quantités au détail. */
export const PAS_KG = 0.5;

/** Somme de deux montants décimaux renvoyés par l'API, en centimes. */
export function additionner(a, b) {
  return (Math.round(Number(a) * 100) + Math.round(Number(b) * 100)) / 100;
}

/**
 * Regroupe les lignes du panier par marchand, dans l'ordre du panier :
 * [{ marchand_id, lignes }]. Le marchand vient de chaque ligne (API).
 */
export function grouperParMarchand(lignes) {
  const groupes = new Map();

  for (const ligne of lignes) {
    const cle = ligne.marchand_id ?? '';

    if (!groupes.has(cle)) {
      groupes.set(cle, {
        marchand_id: ligne.marchand_id ?? null,
        marchand_nom: ligne.marchand_nom ?? null,
        lignes: [],
      });
    } else if (!groupes.get(cle).marchand_nom && ligne.marchand_nom) {
      groupes.get(cle).marchand_nom = ligne.marchand_nom;
    }

    groupes.get(cle).lignes.push(ligne);
  }

  return [...groupes.values()];
}

/** Arrondit une saisie au pas de 0,5 kg, sans descendre sous le pas. */
export function arrondirAuPas(valeur) {
  const nombre = Number(String(valeur).replace(',', '.'));

  if (!Number.isFinite(nombre) || nombre <= 0) {
    return PAS_KG;
  }

  return Math.max(PAS_KG, Math.round(nombre / PAS_KG) * PAS_KG);
}
