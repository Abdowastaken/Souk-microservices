/** Illustrations vectorielles originales (aucune image externe). */

export function Tomate({ className, style }) {
  return (
    <svg viewBox="0 0 120 120" className={className} style={style} aria-hidden="true">
      <ellipse cx="60" cy="68" rx="50" ry="45" style={{ fill: 'var(--color-tomate-500)' }} />
      <ellipse cx="60" cy="68" rx="50" ry="45" fill="url(#tg)" />
      <defs>
        <radialGradient id="tg" cx="35%" cy="30%" r="70%">
          <stop offset="0" stopOpacity=".75" style={{ stopColor: 'var(--color-tomate-200)' }} />
          <stop offset="1" stopOpacity=".35" style={{ stopColor: 'var(--color-tomate-700)' }} />
        </radialGradient>
      </defs>
      <path d="M60 28 L48 14 L60 20 L72 12 L66 28 L84 24 L68 36 L60 32 L52 36 L36 24 Z" style={{ fill: 'var(--color-souk-600)' }} />
      <ellipse cx="40" cy="52" rx="9" ry="5" opacity=".35" transform="rotate(-30 40 52)" style={{ fill: 'white' }} />
    </svg>
  );
}

export function Poivron({ className, style }) {
  return (
    <svg viewBox="0 0 120 130" className={className} style={style} aria-hidden="true">
      <path d="M28 40c-10 30-4 70 14 82 10 6 26 6 36 0 18-12 24-52 14-82-8-14-22-12-32-6-10-6-24-8-32 6z" style={{ fill: 'var(--color-agrume-600)' }} />
      <path d="M44 38c-6 26-2 58 8 78M76 38c6 26 2 58-8 78" strokeWidth="3" fill="none" strokeLinecap="round" opacity=".55" style={{ stroke: 'var(--color-agrume-700)' }} />
      <path d="M58 34c0-12 2-22 8-28" strokeWidth="9" strokeLinecap="round" fill="none" style={{ stroke: 'var(--color-souk-600)' }} />
      <path d="M44 38c8-8 24-8 32 0" strokeWidth="6" strokeLinecap="round" fill="none" style={{ stroke: 'var(--color-souk-700)' }} />
      <ellipse cx="42" cy="62" rx="5" ry="14" opacity=".3" style={{ fill: 'white' }} />
    </svg>
  );
}

export function Orange({ className, style }) {
  return (
    <svg viewBox="0 0 100 100" className={className} style={style} aria-hidden="true">
      <circle cx="50" cy="54" r="40" style={{ fill: 'var(--color-agrume-500)' }} />
      <circle cx="50" cy="54" r="40" fill="url(#og)" />
      <defs>
        <radialGradient id="og" cx="35%" cy="30%" r="75%">
          <stop offset="0" stopOpacity=".8" style={{ stopColor: 'var(--color-safran-200)' }} />
          <stop offset="1" stopOpacity=".3" style={{ stopColor: 'var(--color-agrume-700)' }} />
        </radialGradient>
      </defs>
      <path d="M50 16c6-8 16-8 22-4-4 8-14 10-22 4z" style={{ fill: 'var(--color-souk-600)' }} />
    </svg>
  );
}

export function Brocoli({ className, style }) {
  return (
    <svg viewBox="0 0 120 120" className={className} style={style} aria-hidden="true">
      <path d="M52 70h16l6 42H46z" style={{ fill: 'var(--color-souk-300)' }} />
      <g style={{ fill: 'var(--color-souk-600)' }}>
        <circle cx="34" cy="52" r="22" /><circle cx="60" cy="36" r="26" /><circle cx="86" cy="52" r="22" />
        <circle cx="60" cy="62" r="22" />
      </g>
      <g style={{ fill: 'var(--color-souk-500)' }}><circle cx="40" cy="44" r="10" /><circle cx="66" cy="28" r="11" /><circle cx="84" cy="46" r="9" /></g>
    </svg>
  );
}

export function Carotte({ className, style }) {
  return (
    <svg viewBox="0 0 60 140" className={className} style={style} aria-hidden="true">
      <path d="M12 40c0-8 36-8 36 0 0 30-14 84-18 96C26 124 12 70 12 40z" style={{ fill: 'var(--color-agrume-400)' }} />
      <path d="M20 60h12M22 84h10M24 106h6" strokeWidth="2.5" strokeLinecap="round" style={{ stroke: 'var(--color-agrume-700)' }} />
      <path d="M30 36C22 20 14 12 10 4M30 36c0-14 2-26 6-34M30 36c8-12 16-18 22-22" strokeWidth="5" strokeLinecap="round" fill="none" style={{ stroke: 'var(--color-souk-600)' }} />
    </svg>
  );
}

export function Feuille({ className, style }) {
  return (
    <svg viewBox="0 0 80 80" className={className} style={style} aria-hidden="true">
      <path d="M8 72C6 30 34 6 72 8c2 38-22 66-64 64z" style={{ fill: 'var(--color-souk-500)' }} />
      <path d="M8 72C26 52 44 34 66 14" strokeWidth="2.5" fill="none" strokeLinecap="round" style={{ stroke: 'var(--color-souk-200)' }} />
    </svg>
  );
}

export function Citron({ className, style }) {
  return (
    <svg viewBox="0 0 120 80" className={className} style={style} aria-hidden="true">
      <path d="M6 42C16 14 46 6 70 8c20 2 40 14 46 34-6 20-26 30-46 30C46 74 16 70 6 42z" style={{ fill: 'var(--color-safran-200)' }} />
      <path d="M6 42H0M116 42h4" strokeWidth="6" strokeLinecap="round" style={{ stroke: 'var(--color-safran-500)' }} />
      <ellipse cx="50" cy="28" rx="18" ry="6" opacity=".35" style={{ fill: 'white' }} />
    </svg>
  );
}

/** Pile de produits du marché, utilisée en héros et dans les panneaux d'authentification. */
export function PileDeMarche({ className }) {
  return (
    <div className={`relative ${className ?? ''}`} aria-hidden="true">
      <Brocoli className="absolute bottom-[18%] right-[4%] w-[34%] flotte" style={{ '--r': '6deg', animationDelay: '.4s' }} />
      <Poivron className="absolute bottom-[28%] left-[30%] z-10 w-[38%] flotte" style={{ '--r': '-4deg', animationDelay: '1s' }} />
      <Carotte className="absolute bottom-[26%] left-[8%] w-[12%] rotate-[-24deg] flotte" style={{ '--r': '-24deg', animationDelay: '.2s' }} />
      <Tomate className="absolute bottom-[6%] left-[12%] z-20 w-[34%] flotte" style={{ animationDelay: '.7s' }} />
      <Tomate className="absolute bottom-[4%] left-[44%] z-20 w-[28%] flotte" style={{ animationDelay: '1.4s' }} />
      <Orange className="absolute bottom-[8%] right-[6%] z-10 w-[26%] flotte" style={{ animationDelay: '.1s' }} />
      <Feuille className="absolute left-[2%] top-[22%] w-[14%] rotate-[-20deg]" />
      <Feuille className="absolute right-[10%] top-[10%] w-[10%] rotate-[40deg]" />
    </div>
  );
}
