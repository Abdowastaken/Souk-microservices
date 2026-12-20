import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useState,
} from 'react';
import { authApi } from '../api/authApi';
import {
  CLE_JETON,
  EVENEMENT_DECONNEXION,
  messageErreur,
} from '../api/client';

const Contexte = createContext(null);

export function AuthProvider({ children }) {
  const [utilisateur, setUtilisateur] = useState(null);
  const [chargement, setChargement] = useState(true);
  const [erreurChargement, setErreurChargement] = useState(null);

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
      .catch((erreur) => {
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

  // Le jeton est partagé par tous les onglets (localStorage) : une connexion
  // ou une déconnexion dans un autre onglet remplace la session de celui-ci.
  // Sans cela, un onglet resté sur l'espace marchand enverrait le jeton d'un
  // autre compte (livreur, client…) et chaque appel répondrait 403
  // « Rôle insuffisant ». On relit donc le profil du nouveau jeton : la garde
  // de route renvoie ensuite vers l'espace du bon rôle, ou vers /login.
  useEffect(() => {
    let version = 0;

    const gestionnaire = (evenement) => {
      if (evenement.key !== CLE_JETON && evenement.key !== null) {
        return;
      }

      const courante = ++version;

      if (!localStorage.getItem(CLE_JETON)) {
        setUtilisateur(null);
        return;
      }

      authApi
        .moi()
        .then((profil) => {
          if (courante === version) {
            setUtilisateur(profil);
          }
        })
        .catch(() => {
          if (courante === version) {
            setUtilisateur(null);
          }
        });
    };

    window.addEventListener('storage', gestionnaire);

    return () => {
      window.removeEventListener('storage', gestionnaire);
    };
  }, []);

  const connexion = useCallback(async (donnees) => {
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

  const inscription = useCallback(async (donnees) => {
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

export function useAuth() {
  const contexte = useContext(Contexte);

  if (!contexte) {
    throw new Error('useAuth doit être utilisé dans un AuthProvider.');
  }

  return contexte;
}
