import { useState } from 'react';
import { BellRing } from 'lucide-react';
import { notificationsApi } from '../../api/notificationsApi';
import { useToast } from '../../context/ToastContext';
import { TEXTES_TEMPS_REEL } from '../../i18n/textes';
import { useEcouteTempsReel, useTempsReel } from '../../realtime/TempsReelContext';
import { bip } from '../../realtime/signalSonore';
import { Button, Modal } from '../ui';

/** Types affichés autrement qu'en toast : popup d'offre (livreur), alerte centrée (client). */
const TYPES_HORS_TOAST = new Set(['offre.recue', 'livraison.proche']);
const TYPES_ALERTE = new Set(['livraison.echouee', 'livraison.sans_livreur', 'commande.decision_stock_requise', 'course.annulee', 'offre.annulee']);

/**
 * Affichage global des notifications reçues en temps réel : un toast pour
 * chaque étape, et une alerte centrée quand le livreur est à moins de 100 m
 * (texte rédigé par le serveur, bip optionnel). Rien n'est fabriqué ici.
 */
export function AlertesTempsReel() {
  const { afficher } = useToast();
  const { setNonLues } = useTempsReel();
  const [proche, setProche] = useState(null);

  useEcouteTempsReel({
    surNotification: (notification) => {
      if (notification.type === 'livraison.proche') {
        setProche(notification);
        bip();
        return;
      }

      if (!TYPES_HORS_TOAST.has(notification.type)) {
        afficher(`${notification.titre} : ${notification.corps}`, TYPES_ALERTE.has(notification.type) ? 'alerte' : 'info');
      }
    },
  });

  const compris = async () => {
    const notification = proche;
    setProche(null);

    if (notification && !notification.lue) {
      try {
        await notificationsApi.marquerLue(notification.id);
        setNonLues((valeur) => Math.max(0, valeur - 1));
      } catch {
        // La notification reste non lue dans la cloche : sans gravité.
      }
    }
  };

  return (
    <Modal
      ouvert={Boolean(proche)}
      titre={proche?.titre ?? ''}
      fermable={false}
      role="alertdialog"
      taille="max-w-md"
      pied={
        <Button onClick={compris} className="min-h-12 w-full text-base sm:w-auto">
          {TEXTES_TEMPS_REEL.proche.compris}
        </Button>
      }
    >
      <div className="flex items-start gap-4" aria-live="assertive">
        <span className="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-agrume-50 text-agrume-700">
          <BellRing aria-hidden="true" className="h-6 w-6 motion-safe:animate-pulse" />
        </span>
        <p className="text-base text-encre-800">{proche?.corps}</p>
      </div>
    </Modal>
  );
}
