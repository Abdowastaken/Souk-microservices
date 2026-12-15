import { createElement, useEffect, useRef, useState } from 'react';
import { useDansVue } from '../hooks/useDansVue';
import { mouvementReduit, useVariablesDefilement } from '../hooks/useDefilement';

/**
 * Fait apparaître son contenu quand il entre dans l'écran.
 * `variante` : 'haut' (défaut) | 'gauche' | 'droite' | 'zoom' | 'flou' | 'rotation'.
 * `delai` en ms permet d'échelonner une grille (effet cascade).
 */
export function Reveal({
  as: Balise = 'div',
  variante = 'haut',
  delai = 0,
  className = '',
  children,
  ...reste
}) {
  const [ref, vu] = useDansVue();

  return createElement(
    Balise,
    {
      ref,
      'data-v': variante === 'haut' ? undefined : variante,
      ...reste,
      style: { '--d': `${delai}ms`, ...(reste.style ?? {}) },
      className: `reveal ${vu ? 'visible' : ''} ${className}`,
    },
    children,
  );
}

/** Barre fine en haut de l'écran : avancement de la lecture de la page. */
export function ProgressionDefilement() {
  const ref = useRef(null);
  useVariablesDefilement(ref);

  return <div ref={ref} className="progression-scroll" aria-hidden="true" />;
}

/**
 * Nombre qui « monte » de 0 à `valeur` quand il devient visible.
 * `format` reçoit le nombre courant et renvoie le texte affiché.
 */
export function Compteur({ valeur, format, duree = 1100, decimales = 0, className = '' }) {
  const [ref, vu] = useDansVue({ seuil: 0.3 });
  const cible = Number(valeur) || 0;
  const [courant, setCourant] = useState(mouvementReduit() ? cible : 0);

  useEffect(() => {
    if (!vu) {
      return undefined;
    }

    if (mouvementReduit()) {
      setCourant(cible);
      return undefined;
    }

    let image = 0;
    const debut = performance.now();

    function pas(maintenant) {
      const t = Math.min(1, (maintenant - debut) / duree);
      const adouci = 1 - (1 - t) ** 3;
      setCourant(cible * adouci);

      if (t < 1) {
        image = requestAnimationFrame(pas);
      }
    }

    image = requestAnimationFrame(pas);

    return () => cancelAnimationFrame(image);
  }, [vu, cible, duree]);

  const arrondi = Number(courant.toFixed(decimales));

  return (
    <span ref={ref} className={className}>
      {format
        ? format(arrondi)
        : new Intl.NumberFormat('fr-FR', {
            minimumFractionDigits: decimales,
            maximumFractionDigits: decimales,
          }).format(arrondi)}
    </span>
  );
}
