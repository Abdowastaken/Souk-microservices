import { useEffect, useMemo, useState } from 'react';
import { Crosshair, LocateFixed, MapPin } from 'lucide-react';
import { Marker, useMapEvents } from 'react-leaflet';
import { ZOOM_QUARTIER } from '../../config/carte';
import { formaterCoordonnee } from '../../i18n/libelles';
import { TEXTES_CARTE } from '../../i18n/textes';
import { useMouvementReduit } from '../../hooks/useMouvementReduit';
import { Button } from '../ui';
import { CarteSouk } from './CarteSouk';
import { iconeRepere } from './icones';

const T = TEXTES_CARTE.selecteur;

/** Six décimales (≈ 11 cm), comme DECIMAL(9,6) côté API. */
function arrondir(valeur) {
  return Math.round(valeur * 1e6) / 1e6;
}

function versPosition({ lat, lng }) {
  return { latitude: arrondir(lat), longitude: arrondir(lng) };
}

function PlacerAuClic({ onChange }) {
  useMapEvents({
    click: (evenement) => onChange(versPosition(evenement.latlng)),
  });

  return null;
}

/**
 * Choix d'un point sur la carte : clic ou toucher, repère déplaçable, bouton
 * « au centre de la carte » (utilisable au clavier : flèches pour déplacer la
 * carte, puis ce bouton) et « ma position » (géolocalisation du navigateur).
 * La carte s'ouvre sur `centre` (le marché) ou, à défaut, sur le cadre par défaut.
 */
export function SelecteurPosition({
  valeur,
  onChange,
  centre,
  lieu,
  libelle = T.libelle,
  aide = T.aide,
  libelleCarte = T.carte,
  erreur,
  required = false,
  type = 'client',
  className = 'h-72 sm:h-80',
}) {
  const [carte, setCarte] = useState(null);
  const [localisation, setLocalisation] = useState(null);
  const mouvementReduit = useMouvementReduit();
  const icone = useMemo(() => iconeRepere(type), [type]);
  const point = valeur?.latitude != null && valeur?.longitude != null ? [valeur.latitude, valeur.longitude] : null;
  const vue = point ?? (centre?.latitude != null && centre?.longitude != null ? [centre.latitude, centre.longitude] : null);

  // Le centre (marché) peut arriver après le premier rendu de la carte.
  useEffect(() => {
    if (carte && !point && vue) {
      carte.setView(vue, ZOOM_QUARTIER, { animate: !mouvementReduit });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- seulement quand le centre arrive
  }, [carte, centre?.latitude, centre?.longitude]);

  // Repère fourni de l'extérieur (édition, saisie des coordonnées) : la carte le
  // montre s'il est hors champ ou si elle est encore au cadrage national.
  useEffect(() => {
    if (!carte || !point) {
      return;
    }

    if (!carte.getBounds().contains(point) || carte.getZoom() < ZOOM_QUARTIER - 3) {
      carte.setView(point, ZOOM_QUARTIER, { animate: !mouvementReduit });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- seulement quand le repère change
  }, [carte, valeur?.latitude, valeur?.longitude]);

  function placerAuCentre() {
    if (carte) {
      onChange(versPosition(carte.getCenter()));
    }
  }

  function utiliserMaPosition() {
    if (!navigator.geolocation) {
      setLocalisation('erreur');
      return;
    }

    setLocalisation('encours');
    navigator.geolocation.getCurrentPosition(
      ({ coords }) => {
        const position = versPosition({ lat: coords.latitude, lng: coords.longitude });
        onChange(position);
        carte?.setView([position.latitude, position.longitude], Math.max(carte.getZoom(), ZOOM_QUARTIER), { animate: !mouvementReduit });
        setLocalisation(null);
      },
      () => setLocalisation('erreur'),
      { enableHighAccuracy: true, timeout: 15_000, maximumAge: 30_000 },
    );
  }

  return (
    <fieldset className="space-y-2">
      <legend className="text-sm font-medium text-encre-700">
        {libelle}
        {required ? <span aria-hidden="true" className="text-tomate-600"> *</span> : null}
      </legend>
      {aide ? <p className="text-xs text-encre-500">{aide}</p> : null}

      <CarteSouk centre={vue} libelle={libelleCarte} className={className} refCarte={setCarte}>
        <PlacerAuClic onChange={onChange} />
        {point ? (
          <Marker
            position={point}
            icon={icone}
            draggable
            keyboard={false}
            eventHandlers={{ dragend: (evenement) => onChange(versPosition(evenement.target.getLatLng())) }}
          />
        ) : null}
      </CarteSouk>

      <div className="flex flex-wrap items-center gap-2">
        <Button variante="secondaire" icone={Crosshair} onClick={placerAuCentre} disabled={!carte}>
          {T.placerCentre}
        </Button>
        <Button variante="secondaire" icone={LocateFixed} enCours={localisation === 'encours'} onClick={utiliserMaPosition}>
          {localisation === 'encours' ? T.localisation : T.maPosition}
        </Button>
      </div>

      <p aria-live="polite" className="flex items-center gap-1.5 text-xs text-encre-600">
        <MapPin aria-hidden="true" className="h-3.5 w-3.5" />
        {point ? T.repere(formaterCoordonnee(point[0]), formaterCoordonnee(point[1])) : T.aucun}
        {!point && lieu ? ` ${T.centreSur(lieu)}` : null}
      </p>
      {localisation === 'erreur' ? <p className="text-xs font-medium text-safran-800">{T.positionRefusee}</p> : null}
      {erreur ? <p role="alert" className="text-xs font-medium text-tomate-700">{erreur}</p> : null}
    </fieldset>
  );
}
