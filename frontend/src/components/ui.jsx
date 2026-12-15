import { useDansVue } from '../hooks/useDansVue';
import { classesLibelle } from '../styles/ui';

const CLASSES_TON = {
  neutre: 'bg-encre-100 text-encre-700 ring-encre-200',
  succes: 'bg-souk-100 text-souk-800 ring-souk-200',
  alerte: 'bg-amber-50 text-amber-800 ring-amber-200',
  danger: 'bg-red-50 text-red-700 ring-red-200',
  info: 'bg-blue-50 text-blue-700 ring-blue-200',
};

export function Badge({ children, ton = 'neutre' }) {
  return (
    <span
      className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${CLASSES_TON[ton]}`}
    >
      {children}
    </span>
  );
}

export function Carte({ titre, description, actions, children, animee = true, delai = 0, className = '' }) {
  const [ref, vu] = useDansVue();

  return (
    <section
      ref={ref}
      style={{ '--d': `${delai}ms` }}
      className={`min-w-0 rounded-xl border border-encre-200/80 bg-white/90 p-5 shadow-carte backdrop-blur ${
        animee ? `reveal ${vu ? 'visible' : ''}` : ''
      } ${className}`}
    >
      {titre || description || actions ? (
        <header className="mb-4 flex flex-wrap items-start justify-between gap-3">
          <div>
            {titre ? (
              <h2 className="font-display text-lg font-semibold text-souk-900">{titre}</h2>
            ) : null}
            {description ? (
              <p className="mt-1 text-sm text-encre-600">{description}</p>
            ) : null}
          </div>
          {actions ? <div className="flex flex-wrap gap-2">{actions}</div> : null}
        </header>
      ) : null}
      {children}
    </section>
  );
}

export function Alerte({ ton = 'danger', children }) {
  const classes = {
    neutre: 'border-encre-200 bg-encre-50 text-encre-700',
    succes: 'border-souk-200 bg-souk-50 text-souk-800',
    alerte: 'border-amber-200 bg-amber-50 text-amber-800',
    danger: 'border-red-200 bg-red-50 text-red-700',
    info: 'border-blue-200 bg-blue-50 text-blue-700',
  };

  return (
    <div
      role={ton === 'danger' ? 'alert' : 'status'}
      className={`rounded-lg border px-3 py-2 text-sm ${classes[ton]}`}
    >
      {children}
    </div>
  );
}

export function EtatVide({ children }) {
  return (
    <p className="rounded-lg border border-dashed border-encre-300 px-4 py-6 text-center text-sm text-encre-500">
      {children}
    </p>
  );
}

export function Chargement({ message = 'Chargement…' }) {
  return (
    <p className="animate-pulse py-6 text-center text-sm font-medium text-encre-500">
      {message}
    </p>
  );
}

export function Onglets({ onglets, actif, onChange }) {
  return (
    <nav
      aria-label="Sections"
      className="flex flex-wrap gap-1.5 rounded-xl border border-encre-200/80 bg-white/80 p-1.5 shadow-sm"
    >
      {onglets.map((onglet) => {
        const selectionne = onglet.cle === actif;

        return (
          <button
            key={onglet.cle}
            type="button"
            onClick={() => onChange(onglet.cle)}
            aria-current={selectionne ? 'page' : undefined}
            className={`rounded-lg px-3.5 py-2 text-sm font-semibold transition ${
              selectionne
                ? 'bg-souk-700 text-white shadow-sm'
                : 'text-encre-600 hover:bg-souk-50 hover:text-souk-800'
            }`}
          >
            {onglet.libelle}
          </button>
        );
      })}
    </nav>
  );
}

export function Champ({ libelle, aide, children }) {
  return (
    <label className="block">
      <span className={classesLibelle}>{libelle}</span>
      {children}
      {aide ? <span className="mt-1 block text-xs text-encre-500">{aide}</span> : null}
    </label>
  );
}
