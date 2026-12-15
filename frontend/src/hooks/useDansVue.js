import { useEffect, useRef, useState } from 'react';

/**
 * Indique si un élément est entré dans la fenêtre (IntersectionObserver).
 * Par défaut l'état reste vrai après la première apparition (`une_fois`).
 * Sans IntersectionObserver (vieux navigateurs, tests), l'élément est visible.
 */
export function useDansVue({ uneFois = true, seuil = 0.08, marge = '0px 0px -6% 0px' } = {}) {
  const ref = useRef(null);
  const [vu, setVu] = useState(false);

  useEffect(() => {
    const element = ref.current;

    if (!element) {
      return undefined;
    }

    if (typeof IntersectionObserver === 'undefined') {
      setVu(true);
      return undefined;
    }

    const observateur = new IntersectionObserver(
      ([entree]) => {
        if (entree.isIntersecting) {
          setVu(true);
          if (uneFois) {
            observateur.disconnect();
          }
        } else if (!uneFois) {
          setVu(false);
        }
      },
      { threshold: seuil, rootMargin: marge },
    );

    observateur.observe(element);

    return () => observateur.disconnect();
  }, [uneFois, seuil, marge]);

  return [ref, vu];
}
