import { useState, type ReactNode } from 'react';

/**
 * Photo locale (public/images/…) avec repli élégant : si le fichier est absent,
 * on affiche `repli` (illustration SVG) au lieu d'une image cassée.
 */
export function Photo({
  src,
  alt,
  className = '',
  repli,
}: {
  src: string;
  alt: string;
  className?: string;
  repli?: ReactNode;
}) {
  const [absente, setAbsente] = useState(false);

  if (absente) {
    return <div className={className}>{repli}</div>;
  }

  return (
    <img
      src={src}
      alt={alt}
      loading="lazy"
      decoding="async"
      onError={() => setAbsente(true)}
      className={`object-cover ${className}`}
    />
  );
}
