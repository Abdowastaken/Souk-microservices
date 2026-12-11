/** Produit détouré (public/produits/<nom>.webp, fond transparent). */
export function Cutout({
  nom,
  className = '',
  style,
}: {
  nom: string;
  className?: string;
  style?: React.CSSProperties;
}) {
  return (
    <img
      src={`/produits/${nom}.webp`}
      alt=""
      aria-hidden="true"
      draggable={false}
      decoding="async"
      style={style}
      className={`select-none object-contain drop-shadow-[0_18px_18px_rgba(29,52,20,0.22)] ${className}`}
    />
  );
}
