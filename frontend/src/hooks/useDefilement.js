import { useEffect, useState } from 'react';

const REDUIT = '(prefers-reduced-motion: reduce)';

export function mouvementReduit() {
  return typeof window !== 'undefined' && window.matchMedia?.(REDUIT).matches;
}

/**
 * Écrit la position de défilement dans des variables CSS d'un élément
 * (`--sy` en pixels, `--p` de 0 à 1) sans re-rendre React : idéal pour le
 * parallaxe et la barre de progression.
 */
export function useVariablesDefilement(ref) {
  useEffect(() => {
    const element = ref.current;

    if (!element || mouvementReduit()) {
      return undefined;
    }

    let image = 0;

    function mettreAJour() {
      image = 0;
      const max = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
      element.style.setProperty('--sy', String(Math.round(window.scrollY)));
      element.style.setProperty('--p', String(Math.min(1, window.scrollY / max)));
    }

    function surDefilement() {
      if (!image) {
        image = requestAnimationFrame(mettreAJour);
      }
    }

    mettreAJour();
    window.addEventListener('scroll', surDefilement, { passive: true });
    window.addEventListener('resize', surDefilement);

    return () => {
      window.removeEventListener('scroll', surDefilement);
      window.removeEventListener('resize', surDefilement);
      cancelAnimationFrame(image);
    };
  }, [ref]);
}

/** Vrai dès que la page a défilé de plus de `seuil` pixels. */
export function useAPeineDefile(seuil = 24) {
  const [defile, setDefile] = useState(false);

  useEffect(() => {
    function mesurer() {
      setDefile(window.scrollY > seuil);
    }

    mesurer();
    window.addEventListener('scroll', mesurer, { passive: true });

    return () => window.removeEventListener('scroll', mesurer);
  }, [seuil]);

  return defile;
}
