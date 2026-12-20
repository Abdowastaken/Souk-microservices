import { useEffect, useRef, useState } from 'react';
import { OSRM_PROFIL, OSRM_URL, PROFIL_PAR_VEHICULE, RECALCUL_ITINERAIRE_M, RECALCUL_ITINERAIRE_MS } from '../config/carte';

/** Distance à vol d'oiseau en mètres (haversine), pour décider d'un recalcul. */
export function distanceM(a, b) {
  const rad = (degres) => (degres * Math.PI) / 180;
  const dLat = rad(b.latitude - a.latitude);
  const dLon = rad(b.longitude - a.longitude);
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a.latitude)) * Math.cos(rad(b.latitude)) * Math.sin(dLon / 2) ** 2;

  return 2 * 6_371_000 * Math.asin(Math.sqrt(h));
}

/** Cache des itinéraires (clé arrondie à ~11 m), partagé par toute la page. */
const CACHE = new Map();
const TAILLE_CACHE = 30;

function cle(origine, destination) {
  const r = (valeur) => valeur.toFixed(4);

  return `${OSRM_PROFIL}|${r(origine.latitude)},${r(origine.longitude)}|${r(destination.latitude)},${r(destination.longitude)}`;
}

async function calculer(origine, destination, signal) {
  const cleCache = cle(origine, destination);

  if (CACHE.has(cleCache)) {
    return CACHE.get(cleCache);
  }

  const url = `${OSRM_URL}/route/v1/${OSRM_PROFIL}/${origine.longitude},${origine.latitude};${destination.longitude},${destination.latitude}?overview=full&geometries=geojson&alternatives=false&steps=false`;
  const reponse = await fetch(url, { signal });

  if (!reponse.ok) {
    throw new Error(`OSRM ${reponse.status}`);
  }

  const corps = await reponse.json();
  const route = corps.code === 'Ok' ? corps.routes?.[0] : null;

  if (!route?.geometry?.coordinates?.length) {
    throw new Error(corps.code ?? 'OSRM sans itinéraire');
  }

  const resultat = {
    trace: route.geometry.coordinates.map(([longitude, latitude]) => [latitude, longitude]),
    distance: route.distance,
    duree: route.duration,
  };

  CACHE.set(cleCache, resultat);

  if (CACHE.size > TAILLE_CACHE) {
    CACHE.delete(CACHE.keys().next().value);
  }

  return resultat;
}

/**
 * Itinéraire OSRM entre la position du livreur et sa cible. Recalcul quand la
 * cible change, après un déplacement de plus de 100 m, ou au plus toutes les
 * 30 s ; les réponses sont mises en cache. En cas d'échec : statut « echec »,
 * l'écran trace une ligne droite.
 *
 * `indicatif` : le profil servi par OSRM n'est pas celui du véhicule (le
 * serveur de démonstration ne calcule que des trajets en voiture).
 */
export function useItineraire(origine, destination, vehicule) {
  const [etat, setEtat] = useState({ statut: 'attente', trace: null, distance: null, duree: null });
  const dernier = useRef(null);
  const sequence = useRef(0);
  const indicatif = (PROFIL_PAR_VEHICULE[vehicule] ?? OSRM_PROFIL) !== OSRM_PROFIL;

  const lat = origine?.latitude;
  const lon = origine?.longitude;
  const destLat = destination?.latitude;
  const destLon = destination?.longitude;

  useEffect(() => {
    if (lat == null || lon == null || destLat == null || destLon == null) {
      return undefined;
    }

    const depart = { latitude: lat, longitude: lon };
    const arrivee = { latitude: destLat, longitude: destLon };
    const precedent = dernier.current;
    const memeCible = precedent && precedent.arrivee.latitude === destLat && precedent.arrivee.longitude === destLon;

    if (
      memeCible &&
      distanceM(precedent.depart, depart) < RECALCUL_ITINERAIRE_M &&
      Date.now() - precedent.le < RECALCUL_ITINERAIRE_MS
    ) {
      return undefined;
    }

    dernier.current = { depart, arrivee, le: Date.now() };
    sequence.current += 1;
    const numero = sequence.current;
    const controleur = new AbortController();
    const delai = window.setTimeout(() => controleur.abort(), 8000);

    if (!memeCible) {
      setEtat({ statut: 'calcul', trace: null, distance: null, duree: null });
    }

    // Une réponse tardive d'un calcul précédent n'écrase jamais le plus récent.
    calculer(depart, arrivee, controleur.signal)
      .then((resultat) => numero === sequence.current && setEtat({ statut: 'ok', ...resultat }))
      .catch(() => numero === sequence.current && setEtat({ statut: 'echec', trace: null, distance: distanceM(depart, arrivee), duree: null }))
      .finally(() => window.clearTimeout(delai));

    return undefined;
  }, [lat, lon, destLat, destLon]);

  return { ...etat, indicatif };
}
