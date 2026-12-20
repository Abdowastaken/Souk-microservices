import L from 'leaflet';

/** Repère Leaflet aux couleurs de la charte (classes de theme.css, aucune image). */
export function iconeRepere(type = 'client') {
  return L.divIcon({
    className: 'repere-souk',
    html: `<span class="repere-souk__pastille repere-souk__pastille--${type}"></span>`,
    iconSize: type === 'livreur' ? [22, 22] : [30, 30],
    iconAnchor: type === 'livreur' ? [11, 11] : [15, 30],
  });
}
