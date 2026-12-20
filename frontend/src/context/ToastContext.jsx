import { createContext, useCallback, useContext, useMemo, useRef, useState } from 'react';
import { Toast } from '../components/ui';

const Contexte = createContext(null);
const DUREE_MS = 4500;

/** Notifications éphémères (succès d'une action, erreur réseau…). */
export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([]);
  const compteur = useRef(0);

  const retirer = useCallback((id) => {
    setToasts((liste) => liste.filter((toast) => toast.id !== id));
  }, []);

  const afficher = useCallback(
    (message, ton = 'succes') => {
      compteur.current += 1;
      const id = compteur.current;
      setToasts((liste) => [...liste, { id, message, ton }]);
      window.setTimeout(() => retirer(id), DUREE_MS);
    },
    [retirer],
  );

  const valeur = useMemo(() => ({ afficher }), [afficher]);

  return (
    <Contexte.Provider value={valeur}>
      {children}
      <div aria-live="polite" className="pointer-events-none fixed inset-x-0 bottom-0 z-[70] flex flex-col items-center gap-2 p-4 sm:items-end">
        {toasts.map((toast) => (
          <Toast key={toast.id} ton={toast.ton} message={toast.message} onFermer={() => retirer(toast.id)} />
        ))}
      </div>
    </Contexte.Provider>
  );
}

export function useToast() {
  const contexte = useContext(Contexte);

  if (!contexte) {
    throw new Error('useToast doit être utilisé dans un ToastProvider.');
  }

  return contexte;
}
