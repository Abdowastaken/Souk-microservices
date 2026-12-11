import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useState,
  type ReactNode,
} from 'react';
import { authApi } from '../api/authApi';
import {
  CLE_JETON,
  EVENEMENT_DECONNEXION,
  messageErreur,
} from '../api/client';
import type {
  DonneesConnexion,
  DonneesInscription,
  Utilisateur,
} from '../types/auth';

interface ContexteAuth {
  utilisateur: Utilisateur | null;
  chargement: boolean;
  connexion: (donnees: DonneesConnexion) => Promise<Utilisateur>;
  inscription: (donnees: DonneesInscription) => Promise<Utilisateur>;
  deconnexion: () => void;
  rafraichirProfil: () => Promise<void>;
  erreurChargement: string | null;
}

const Contexte = createContext<ContexteAuth | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [utilisateur, setUtilisateur] = useState<Utilisateur | null>(null);
  const [chargement, setChargement] = useState(true);
  const [erreurChargement, setErreurChargement] = useState<string | null>(null);

  useEffect(() => {
    const jeton = localStorage.getItem(CLE_JETON);

    if (!jeton) {
      setChargement(false);
      return;
    }

    let monte = true;

    authApi
      .moi()
      .then((profil) => {
        if (monte) {
          setUtilisateur(profil);
        }
      })
      .catch((erreur: unknown) => {
        if (monte) {
          localStorage.removeItem(CLE_JETON);
          setUtilisateur(null);
          setErreurChargement(messageErreur(erreur));
        }
      })
      .finally(() => {
        if (monte) {
          setChargement(false);
        }
      });

    return () => {
      monte = false;
    };
  }, []);

  useEffect(() => {
    const gestionnaire = () => {
      setUtilisateur(null);
    };

    window.addEventListener(EVENEMENT_DECONNEXION, gestionnaire);

    return () => {
      window.removeEventListener(EVENEMENT_DECONNEXION, gestionnaire);
    };
  }, []);

  const connexion = useCallback(async (donnees: DonneesConnexion) => {
    const reponse = await authApi.connexion(donnees);
    localStorage.setItem(CLE_JETON, reponse.jeton);
    setUtilisateur(reponse.utilisateur);
    setErreurChargement(null);

    return reponse.utilisateur;
  }, []);

  const deconnexion = useCallback(() => {
    localStorage.removeItem(CLE_JETON);
    setUtilisateur(null);
    void authApi.deconnexion().catch(() => undefined);
  }, []);

  const inscription = useCallback(async (donnees: DonneesInscription) => {
    const reponse = await authApi.inscription(donnees);
    return reponse.utilisateur;
  }, []);

  const rafraichirProfil = useCallback(async () => {
    const profil = await authApi.moi();
    setUtilisateur(profil);
  }, []);

  return (
    <Contexte.Provider
      value={{
        utilisateur,
        chargement,
        connexion,
        inscription,
        deconnexion,
        rafraichirProfil,
        erreurChargement,
      }}
    >
      {children}
    </Contexte.Provider>
  );
}

export function useAuth(): ContexteAuth {
  const contexte = useContext(Contexte);

  if (!contexte) {
    throw new Error('useAuth doit être utilisé dans un AuthProvider.');
  }

  return contexte;
}
