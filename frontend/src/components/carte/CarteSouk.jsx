import 'leaflet/dist/leaflet.css';
import { useEffect } from 'react';
import { MapContainer, TileLayer, useMap } from 'react-leaflet';
import { ATTRIBUTION_OSM, CADRE_PAR_DEFAUT, TUILES_URL, ZOOM_QUARTIER } from '../../config/carte';
import { useMouvementReduit } from '../../hooks/useMouvementReduit';

/** Recalcule la taille quand le conteneur change (plein écran, onglet affiché). */
function TailleAJour({ cle }) {
  const carte = useMap();

  useEffect(() => {
    const minuteur = window.setTimeout(() => carte.invalidateSize(), 50);

    return () => window.clearTimeout(minuteur);
  }, [carte, cle]);

  return null;
}

/**
 * Carte OpenStreetMap partagée. L'attribution « © OpenStreetMap contributors »
 * reste toujours visible (contrôle Leaflet). Le conteneur est isolé : les
 * couches Leaflet (z-index jusqu'à 1000) ne passent jamais au-dessus de la
 * barre supérieure, des modales ou des toasts.
 */
export function CarteSouk({ centre, zoom = ZOOM_QUARTIER, cadre, libelle, className = 'h-72', cleTaille, refCarte, children }) {
  const mouvementReduit = useMouvementReduit();

  return (
    <div role="region" aria-label={libelle} className={`isolate overflow-hidden rounded-2xl border border-encre-200 bg-encre-50 ${className}`}>
      <MapContainer
        ref={refCarte}
        center={centre ?? undefined}
        zoom={centre ? zoom : undefined}
        bounds={centre ? undefined : (cadre ?? CADRE_PAR_DEFAUT)}
        className="h-full w-full"
        scrollWheelZoom={false}
        zoomAnimation={!mouvementReduit}
        fadeAnimation={!mouvementReduit}
        markerZoomAnimation={!mouvementReduit}
        keyboard
      >
        <TileLayer url={TUILES_URL} attribution={ATTRIBUTION_OSM} />
        <TailleAJour cle={cleTaille} />
        {children}
      </MapContainer>
    </div>
  );
}
