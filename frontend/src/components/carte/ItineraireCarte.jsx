import { useEffect, useMemo, useState } from 'react';
import { ExternalLink, Maximize2, Navigation, X } from 'lucide-react';
import { Marker, Polyline, useMap } from 'react-leaflet';
import { MODE_GOOGLE_PAR_VEHICULE } from '../../config/carte';
import { useItineraire } from '../../hooks/useItineraire';
import { useMouvementReduit } from '../../hooks/useMouvementReduit';
import { formaterDistance, formaterDuree } from '../../i18n/libelles';
import { TEXTES_CARTE } from '../../i18n/textes';
import { classesBoutonSecondaire } from '../../styles/ui';
import { Button } from '../ui';
import { CarteSouk } from './CarteSouk';
import { iconeRepere } from './icones';

const T = TEXTES_CARTE.itineraire;

/** Cadre la carte sur le départ et la cible quand la cible change. */
function Cadrer({ points, cle }) {
  const carte = useMap();
  const mouvementReduit = useMouvementReduit();

  useEffect(() => {
    if (points.length === 1) {
      carte.setView(points[0], Math.max(carte.getZoom(), 15), { animate: !mouvementReduit });
    } else if (points.length > 1) {
      carte.fitBounds(points, { padding: [40, 40], maxZoom: 17, animate: !mouvementReduit });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- recadrage à chaque nouvelle cible seulement
  }, [carte, cle]);

  return null;
}

function lienGoogle(origine, destination, vehicule) {
  const parametres = new URLSearchParams({
    api: '1',
    destination: `${destination.latitude},${destination.longitude}`,
    travelmode: MODE_GOOGLE_PAR_VEHICULE[vehicule] ?? 'driving',
  });

  if (origine) {
    parametres.set('origin', `${origine.latitude},${origine.longitude}`);
  }

  return `https://www.google.com/maps/dir/?${parametres.toString()}`;
}

/**
 * Itinéraire du livreur (OSRM) de sa position vers le marché ou le client.
 * Échec du calcul : ligne droite, message et lien « Ouvrir dans Google Maps ».
 * Sur mobile, un bouton ouvre la carte en plein écran.
 */
export function ItineraireCarte({ origine, destination, vehicule, cible, libelleCible }) {
  const [pleinEcran, setPleinEcran] = useState(false);
  const itineraire = useItineraire(origine, destination, vehicule);
  const iconeLivreur = useMemo(() => iconeRepere('livreur'), []);
  const iconeCible = useMemo(() => iconeRepere(cible === 'marche' ? 'marche' : 'client'), [cible]);

  useEffect(() => {
    if (!pleinEcran) {
      return undefined;
    }

    const touche = (evenement) => evenement.key === 'Escape' && setPleinEcran(false);
    document.addEventListener('keydown', touche);

    return () => document.removeEventListener('keydown', touche);
  }, [pleinEcran]);

  if (destination?.latitude == null || destination?.longitude == null) {
    return null;
  }

  const pointCible = [destination.latitude, destination.longitude];
  const pointDepart = origine ? [origine.latitude, origine.longitude] : null;
  const trace = itineraire.statut === 'ok' ? itineraire.trace : null;
  const ligneDroite = itineraire.statut === 'echec' && pointDepart ? [pointDepart, pointCible] : null;

  return (
    <div className={pleinEcran ? 'fixed inset-0 z-[65] flex flex-col gap-2 bg-creme p-3' : 'space-y-2'}>
      <div className="flex items-center justify-between gap-2 sm:hidden">
        <Button variante="secondaire" icone={pleinEcran ? X : Maximize2} onClick={() => setPleinEcran((v) => !v)} className="w-full">
          {pleinEcran ? T.fermer : T.pleinEcran}
        </Button>
      </div>

      <CarteSouk
        centre={pointDepart ?? pointCible}
        libelle={T.carte(libelleCible)}
        className={pleinEcran ? 'min-h-0 flex-1' : 'h-72 sm:h-96'}
        cleTaille={pleinEcran}
      >
        <Cadrer points={pointDepart ? [pointDepart, pointCible] : [pointCible]} cle={`${cible}-${pointCible.join(',')}-${Boolean(pointDepart)}`} />
        {trace ? <Polyline positions={trace} pathOptions={{ className: 'trace-itineraire' }} /> : null}
        {ligneDroite ? <Polyline positions={ligneDroite} pathOptions={{ className: 'trace-itineraire trace-itineraire--droite' }} /> : null}
        {pointDepart ? <Marker position={pointDepart} icon={iconeLivreur} title={T.vous} keyboard={false} /> : null}
        <Marker position={pointCible} icon={iconeCible} title={cible === 'marche' ? T.marche : T.client} keyboard={false} />
      </CarteSouk>

      <div aria-live="polite" className="space-y-2 text-sm">
        {!pointDepart ? <p className="text-encre-600">{T.attentePosition}</p> : null}
        {pointDepart && itineraire.statut === 'calcul' ? <p className="text-encre-600">{T.calcul}</p> : null}
        {itineraire.statut === 'ok' ? (
          <p className="flex items-center gap-1.5 font-semibold text-encre-900">
            <Navigation aria-hidden="true" className="h-4 w-4 text-souk-700" />
            {T.resume(formaterDistance(itineraire.distance), formaterDuree(itineraire.duree))}
          </p>
        ) : null}
        {itineraire.statut === 'ok' && itineraire.indicatif ? <p className="text-xs text-safran-800">{T.indicatif}</p> : null}
        {itineraire.statut === 'echec' ? (
          <div className="flex flex-wrap items-center gap-2">
            <p className="text-safran-800">{T.echec}</p>
            <a href={lienGoogle(origine, destination, vehicule)} target="_blank" rel="noreferrer" className={classesBoutonSecondaire}>
              <ExternalLink aria-hidden="true" className="h-4 w-4" />
              {T.google}
            </a>
          </div>
        ) : null}
      </div>
    </div>
  );
}
