import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
} from 'react';
import { panierApi } from '../api/panierApi';
import { messageErreur } from '../api/client';
import { useAuth } from './AuthContext';

const Contexte = createContext(null);

const PANIER_VIDE = {
  lignes: [],
  groupes: [],
  total: '0.00',
  nombre_articles: 0,
  problemes: 0,
};

/**
 * État du panier du client connecté.
 * Chargé uniquement pour le rôle « client » ; chaque action renvoie le panier
 * recalculé par le backend (prix, totaux et problèmes de stock inclus).
 */
export function PanierProvider({ children }) {
  const { utilisateur } = useAuth();
  const estClient = utilisateur?.role === 'client';

  const [panier, setPanier] = useState(PANIER_VIDE);
  const [chargement, setChargement] = useState(false);
  // false tant que la première lecture du panier n'est pas terminée.
  const [pret, setPret] = useState(false);
  const [erreur, setErreur] = useState(null);

  const recharger = useCallback(async () => {
    setChargement(true);
    setErreur(null);

    try {
      setPanier(await panierApi.lirePanier());
    } catch (e) {
      setErreur(messageErreur(e));
    } finally {
      setChargement(false);
      setPret(true);
    }
  }, []);

  useEffect(() => {
    if (estClient) {
      recharger();
    } else {
      setPanier(PANIER_VIDE);
    }
  }, [estClient, recharger]);

  /** Exécute une mutation et remplace le panier ; relance l'erreur à l'appelant. */
  const muter = useCallback(async (operation) => {
    const nouveau = await operation();
    setPanier(nouveau);
    return nouveau;
  }, []);

  const valeur = useMemo(
    () => ({
      panier,
      chargement,
      pret,
      erreur,
      nombreArticles: panier.nombre_articles,
      recharger,
      ajouter: (offreId, quantite) =>
        muter(() => panierApi.ajouterLigne(offreId, quantite)),
      modifier: (offreId, quantite) =>
        muter(() => panierApi.modifierLigne(offreId, quantite)),
      retirer: (offreId) => muter(() => panierApi.retirerLigne(offreId)),
      vider: () => muter(() => panierApi.viderPanier()),
      /** Après une validation réussie, le backend a vidé le panier. */
      viderLocalement: () => setPanier(PANIER_VIDE),
    }),
    [panier, chargement, pret, erreur, recharger, muter],
  );

  return <Contexte.Provider value={valeur}>{children}</Contexte.Provider>;
}

// eslint-disable-next-line react-refresh/only-export-components
export function usePanier() {
  const contexte = useContext(Contexte);

  if (!contexte) {
    throw new Error('usePanier doit être utilisé dans un PanierProvider.');
  }

  return contexte;
}
