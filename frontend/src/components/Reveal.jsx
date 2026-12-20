import { createElement } from 'react';

/**
 * Apparition courte (montée + fondu) à l'affichage, échelonnable avec `delai`
 * (ms). Neutralisée par prefers-reduced-motion (theme.css).
 */
export function Reveal({ as: Balise = 'div', delai = 0, className = '', children, ...reste }) {
  return createElement(
    Balise,
    {
      ...reste,
      style: { animationDelay: `${delai}ms`, ...(reste.style ?? {}) },
      className: `animate-monter ${className}`,
    },
    children,
  );
}
