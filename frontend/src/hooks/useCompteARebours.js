import { useEffect, useState } from 'react';

/**
 * Décalage entre l'horloge du serveur et celle du navigateur, à partir du
 * champ `maintenant` d'une réponse : il corrige les comptes à rebours quand
 * l'heure du téléphone est fausse.
 */
export function decalageServeur(maintenantServeur) {
  const serveur = Date.parse(maintenantServeur ?? '');

  return Number.isFinite(serveur) ? serveur - Date.now() : 0;
}

function restantS(echeance, decalageMs) {
  const fin = Date.parse(echeance ?? '');

  return Number.isFinite(fin) ? Math.max(0, (fin - (Date.now() + decalageMs)) / 1000) : null;
}

/**
 * Secondes restantes jusqu'à une échéance donnée par le serveur (ISO 8601),
 * selon l'heure du serveur. null sans échéance.
 */
export function useCompteARebours(echeance, decalageMs = 0) {
  const [restant, setRestant] = useState(() => restantS(echeance, decalageMs));

  useEffect(() => {
    setRestant(restantS(echeance, decalageMs));

    if (!echeance) {
      return undefined;
    }

    const minuteur = window.setInterval(() => {
      const valeur = restantS(echeance, decalageMs);
      setRestant(valeur);

      if (valeur === 0) {
        window.clearInterval(minuteur);
      }
    }, 250);

    return () => window.clearInterval(minuteur);
  }, [echeance, decalageMs]);

  return restant;
}
