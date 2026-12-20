import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { panierApi } from '../api/panierApi';
import { messageErreur } from '../api/client';
import { useAuth } from './AuthContext';

const Contexte = createContext(null);

/** Panier tant que le serveur n'a pas répondu (aucun montant inventé). */
const PANIER_VIDE = {
  marchand_id: null,
  marchand_nom: null,
  marche_id: null,
  marche_nom: null,
  marchands: [],
  nombre_marchands: 0,
  lignes: [],
  nombre_articles: 0,
  problemes: 0,
  sous_total: null,
  frais_livraison_par_commande: null,
  frais_livraison: null,
};

/**
 * État du panier du client connecté (repris de b70cf22, adapté au stock des
 * marchands). Chargé uniquement pour le rôle « client » ; chaque action
 * renvoie le panier recalculé par le backend (prix relus, problèmes de stock).
 * Les erreurs des mutations sont relancées à l'appelant (409 autre marché,
 * stock insuffisant…), qui les affiche au bon endroit.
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
      void recharger();
    } else {
      setPanier(PANIER_VIDE);
      setPret(false);
    }
  }, [estClient, recharger]);

  const muter = useCallback(async (operation) => {
    const nouveau = await operation();
    setPanier(nouveau);
    return nouveau;
  }, []);

  const valeur = useMemo(
    () => ({
      estClient,
      panier,
      chargement,
      pret,
      erreur,
      nombreArticles: panier.nombre_articles,
      recharger,
      ajouter: (stockId, quantite) => muter(() => panierApi.ajouterLigne(stockId, quantite)),
      modifier: (stockId, quantite) => muter(() => panierApi.modifierLigne(stockId, quantite)),
      retirer: (stockId) => muter(() => panierApi.retirerLigne(stockId)),
      vider: () => muter(() => panierApi.viderPanier()),
      /** Après une validation réussie, le backend a vidé le panier : on le relit. */
      apresValidation: recharger,
    }),
    [estClient, panier, chargement, pret, erreur, recharger, muter],
  );

  return <Contexte.Provider value={valeur}>{children}</Contexte.Provider>;
}

export function usePanier() {
  const contexte = useContext(Contexte);

  if (!contexte) {
    throw new Error('usePanier doit être utilisé dans un PanierProvider.');
  }

  return contexte;
}
