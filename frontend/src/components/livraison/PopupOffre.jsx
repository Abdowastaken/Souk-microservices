import { useEffect, useRef } from 'react';
import { Bike, Check, Clock, MapPin, Package, Wallet, X } from 'lucide-react';
import { useCompteARebours } from '../../hooks/useCompteARebours';
import { formaterCompteARebours, formaterDH, formaterDistance, formaterNombre } from '../../i18n/libelles';
import { TEXTES_LIVREUR } from '../../i18n/textes';
import { bip } from '../../realtime/signalSonore';
import { Button, Modal } from '../ui';

const T = TEXTES_LIVREUR.offre;
const PALIERS_ANNONCE = [20, 10, 5];

function Ligne({ icone: Icone, libelle, valeur }) {
  return (
    <div className="flex items-center justify-between gap-3 rounded-xl bg-kraft/50 px-4 py-3">
      <dt className="flex items-center gap-2 text-sm text-encre-700">
        <Icone aria-hidden="true" className="h-4 w-4 text-souk-700" />
        {libelle}
      </dt>
      <dd className="text-right font-semibold text-encre-900">{valeur}</dd>
    </div>
  );
}

/**
 * Offre de course reçue par le livreur : fenêtre centrée, non fermable, avec
 * un compte à rebours calé sur `expire_le` (heure du serveur). Aucune donnée
 * du client n'est affichée avant l'acceptation.
 */
export function PopupOffre({ offre, decalageMs, enCours, onAccepter, onRefuser, onExpiree }) {
  const restant = useCompteARebours(offre?.expire_le, decalageMs);
  const expireeSignalee = useRef(null);
  const annonce = useRef(null);
  const sonne = useRef(null);

  useEffect(() => {
    if (offre?.id && sonne.current !== offre.id) {
      sonne.current = offre.id;
      bip();
    }
  }, [offre?.id]);

  useEffect(() => {
    if (offre?.id && restant === 0 && expireeSignalee.current !== offre.id) {
      expireeSignalee.current = offre.id;
      onExpiree?.(offre);
    }
  }, [offre, restant, onExpiree]);

  if (!offre) {
    return null;
  }

  const secondes = restant === null ? null : Math.ceil(restant);
  const delai = Number(offre.delai_s) || null;
  const part = delai && restant !== null ? Math.min(100, (restant / delai) * 100) : 0;
  const palier = PALIERS_ANNONCE.find((valeur) => secondes !== null && secondes <= valeur && secondes > valeur - 1);

  if (palier) {
    annonce.current = T.srRestant(palier);
  }

  return (
    <Modal ouvert titre={T.titre} description={T.depuis(offre.marche_nom)} fermable={false} role="alertdialog" taille="max-w-md">
      <div className="space-y-4">
        <div>
          <div className="flex items-center justify-between text-sm">
            <span className="flex items-center gap-1.5 text-encre-700">
              <Clock aria-hidden="true" className="h-4 w-4" />
              {T.restant}
            </span>
            <span className="font-display text-2xl font-semibold tabular-nums text-encre-900" aria-hidden="true">
              {secondes === null ? '—' : formaterCompteARebours(secondes)}
            </span>
          </div>
          <div className="mt-2 h-2 overflow-hidden rounded-full bg-encre-100" aria-hidden="true">
            <div className="h-full rounded-full bg-agrume-500 transition-[width] duration-200 motion-reduce:transition-none" style={{ width: `${part}%` }} />
          </div>
          <p className="sr-only" aria-live="assertive">{annonce.current}</p>
        </div>

        <dl className="space-y-2">
          <Ligne icone={Bike} libelle={T.versMarche} valeur={formaterDistance(offre.distance_livreur_marche_m)} />
          <Ligne icone={MapPin} libelle={T.versClient} valeur={formaterDistance(offre.distance_marche_client_m)} />
          <Ligne icone={Wallet} libelle={T.frais} valeur={offre.frais_livraison == null ? '—' : formaterDH(offre.frais_livraison, 2)} />
          {offre.nombre_articles != null ? (
            <Ligne
              icone={Package}
              libelle={T.colis}
              valeur={T.articles(Number(offre.nombre_articles), formaterNombre(offre.poids_total_kg ?? 0, 1))}
            />
          ) : null}
        </dl>

        <p className="text-xs text-encre-600">{T.confidentialite}</p>

        <div className="grid grid-cols-2 gap-3">
          <Button variante="secondaire" icone={X} onClick={() => onRefuser(offre)} disabled={enCours || secondes === 0} className="min-h-12 w-full text-base">
            {T.refuser}
          </Button>
          <Button icone={Check} onClick={() => onAccepter(offre)} enCours={enCours} disabled={secondes === 0} className="min-h-12 w-full text-base">
            {T.accepter}
          </Button>
        </div>
      </div>
    </Modal>
  );
}
