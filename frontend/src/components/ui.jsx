import { useEffect, useId, useRef } from 'react';
import {
  AlertTriangle,
  ArrowDownRight,
  ArrowUpRight,
  CheckCircle2,
  Info,
  Loader2,
  Minus,
  RefreshCw,
  X,
  XCircle,
} from 'lucide-react';
import { TEXTES_UI } from '../i18n/textes';
import {
  CLASSES_TON,
  classesBoutonAccent,
  classesBoutonDanger,
  classesBoutonFantome,
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesChamp,
  classesLibelle,
  classesTableau,
  classesTd,
  classesTh,
} from '../styles/ui';

/*
 * Composants partagés de la charte Souk (SOUK-34).
 * Les noms historiques (Carte, Alerte, EtatVide, Chargement, Onglets, Champ)
 * sont conservés : les sections existantes héritent du nouveau style.
 */

const VARIANTES_BOUTON = {
  primaire: classesBoutonPrimaire,
  accent: classesBoutonAccent,
  secondaire: classesBoutonSecondaire,
  fantome: classesBoutonFantome,
  danger: classesBoutonDanger,
};

export function Button({
  variante = 'primaire',
  icone: Icone,
  enCours = false,
  className = '',
  children,
  type = 'button',
  disabled,
  ...props
}) {
  return (
    <button
      type={type}
      disabled={disabled || enCours}
      aria-busy={enCours || undefined}
      className={`${VARIANTES_BOUTON[variante]} ${className}`}
      {...props}
    >
      {enCours ? (
        <Loader2 aria-hidden="true" className="h-4 w-4 animate-spin" />
      ) : Icone ? (
        <Icone aria-hidden="true" className="h-4 w-4" />
      ) : null}
      {children}
    </button>
  );
}

export function Badge({ children, ton = 'neutre', icone: Icone }) {
  return (
    <span
      className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset ${CLASSES_TON[ton] ?? CLASSES_TON.neutre}`}
    >
      {Icone ? <Icone aria-hidden="true" className="h-3.5 w-3.5" /> : null}
      {children}
    </span>
  );
}

/** Statuts connus → ton du badge. Les statuts inconnus restent neutres. */
const TON_PAR_STATUT = {
  actif: 'succes', active: 'succes', valide: 'succes', validee: 'succes', paye: 'succes',
  livree: 'succes', receptionnee: 'succes', confirmee: 'succes', occupee: 'succes',
  en_attente: 'alerte', a_payer: 'alerte', partiel: 'alerte', ouverte: 'alerte', brouillon: 'alerte',
  contestee: 'accent', masquee: 'neutre', libre: 'neutre', non_paye: 'neutre', epuisee: 'neutre',
  refuse: 'danger', refusee: 'danger', annulee: 'danger', annule: 'danger', litige: 'danger',
  en_retard: 'danger', suspendu: 'danger', rejetee: 'danger', retiree: 'neutre', expire: 'neutre',
  inactif: 'neutre', acceptee: 'info', en_preparation: 'info', en_livraison: 'info', prete_a_recuperer: 'info',
};

export function BadgeStatut({ statut, libelles = {} }) {
  return <Badge ton={TON_PAR_STATUT[statut] ?? 'neutre'}>{libelles[statut] ?? statut}</Badge>;
}

export function Card({ titre, description, actions, children, className = '', as: Balise = 'section' }) {
  const idTitre = useId();

  return (
    <Balise
      aria-labelledby={titre ? idTitre : undefined}
      className={`min-w-0 rounded-2xl border border-encre-200/70 bg-white p-5 shadow-carte sm:p-6 ${className}`}
    >
      {titre || description || actions ? (
        <header className="mb-4 flex flex-wrap items-start justify-between gap-3">
          <div className="min-w-0">
            {titre ? (
              <h2 id={idTitre} className="font-display text-lg font-semibold text-encre-900">
                {titre}
              </h2>
            ) : null}
            {description ? <p className="mt-1 text-sm text-encre-600">{description}</p> : null}
          </div>
          {actions ? <div className="flex flex-wrap gap-2">{actions}</div> : null}
        </header>
      ) : null}
      {children}
    </Balise>
  );
}

/** Alias historique : les props `animee` et `delai` sont acceptées et ignorées. */
export function Carte(props) {
  const { animee: _animee, delai: _delai, ...reste } = props;

  return <Card {...reste} />;
}

const ICONE_TON = { neutre: Info, succes: CheckCircle2, alerte: AlertTriangle, danger: XCircle, info: Info, accent: Info };

export function Alerte({ ton = 'danger', titre, children, action }) {
  const Icone = ICONE_TON[ton];

  return (
    <div
      role={ton === 'danger' ? 'alert' : 'status'}
      className={`flex items-start gap-3 rounded-xl px-4 py-3 text-sm ring-1 ring-inset ${CLASSES_TON[ton]}`}
    >
      <Icone aria-hidden="true" className="mt-0.5 h-4 w-4 shrink-0" />
      <div className="min-w-0 flex-1">
        {titre ? <p className="font-semibold">{titre}</p> : null}
        <div>{children}</div>
      </div>
      {action}
    </div>
  );
}

/** Illustration légère d'un panier vide, aux couleurs du thème. */
function IllustrationVide() {
  return (
    <svg viewBox="0 0 96 72" aria-hidden="true" className="h-16 w-20 text-souk-200">
      <ellipse cx="48" cy="64" rx="34" ry="5" className="fill-encre-100" />
      <path d="M18 30h60l-7 28a4 4 0 0 1-4 3H29a4 4 0 0 1-4-3z" className="fill-kraft stroke-terre-200" strokeWidth="2" />
      <path d="M30 30c0-11 8-18 18-18s18 7 18 18" fill="none" className="stroke-terre-200" strokeWidth="3" strokeLinecap="round" />
      <path d="M33 40v12M43 40v12M53 40v12M63 40v12" className="stroke-terre-200" strokeWidth="2" strokeLinecap="round" />
      <path d="M58 18c4-6 10-7 14-6-1 5-5 9-12 9z" fill="currentColor" />
    </svg>
  );
}

export function EmptyState({ titre = TEXTES_UI.vide, description, action, compact = false }) {
  return (
    <div
      className={`flex flex-col items-center justify-center rounded-xl border border-dashed border-encre-200 bg-creme/60 px-4 text-center ${compact ? 'py-6' : 'py-10'}`}
    >
      <IllustrationVide />
      <p className="mt-3 text-sm font-semibold text-encre-800">{titre}</p>
      {description ? <p className="mt-1 max-w-sm text-sm text-encre-600">{description}</p> : null}
      {action ? <div className="mt-4">{action}</div> : null}
    </div>
  );
}

/** Alias historique : texte libre en enfant. */
export function EtatVide({ children }) {
  return <EmptyState compact titre={children} />;
}

export function Skeleton({ className = 'h-4 w-full' }) {
  return <div aria-hidden="true" className={`squelette rounded-lg ${className}`} />;
}

export function Chargement({ message = TEXTES_UI.chargement }) {
  return (
    <div role="status" className="flex items-center justify-center gap-2 py-8 text-sm font-medium text-encre-600">
      <Loader2 aria-hidden="true" className="h-4 w-4 animate-spin text-souk-600" />
      {message}
    </div>
  );
}

export function Onglets({ onglets, actif, onChange }) {
  return (
    <nav
      aria-label={TEXTES_UI.sections}
      className="flex gap-1 overflow-x-auto rounded-xl border border-encre-200/70 bg-white p-1 shadow-sm"
    >
      {onglets.map((onglet) => {
        const selectionne = onglet.cle === actif;

        return (
          <button
            key={onglet.cle}
            type="button"
            onClick={() => onChange(onglet.cle)}
            aria-current={selectionne ? 'page' : undefined}
            className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-semibold transition ${
              selectionne ? 'bg-souk-600 text-white shadow-sm' : 'text-encre-600 hover:bg-souk-50 hover:text-souk-800'
            }`}
          >
            {onglet.libelle}
          </button>
        );
      })}
    </nav>
  );
}

/** Alias historique : libellé englobant un champ déjà rendu. */
export function Champ({ libelle, aide, children }) {
  return (
    <label className="block">
      <span className={classesLibelle}>{libelle}</span>
      {children}
      {aide ? <span className="mt-1 block text-xs text-encre-500">{aide}</span> : null}
    </label>
  );
}

function EnveloppeChamp({ id, libelle, aide, erreur, requis, children }) {
  return (
    <div>
      <label htmlFor={id} className={classesLibelle}>
        {libelle}
        {requis ? <span className="text-tomate-600"> *</span> : null}
      </label>
      {children}
      {erreur ? (
        <p id={`${id}-erreur`} className="mt-1.5 flex items-center gap-1 text-xs font-medium text-tomate-700">
          <AlertTriangle aria-hidden="true" className="h-3.5 w-3.5" />
          {erreur}
        </p>
      ) : aide ? (
        <p id={`${id}-aide`} className="mt-1.5 text-xs text-encre-500">{aide}</p>
      ) : null}
    </div>
  );
}

function attributsAccessibles(id, erreur, aide) {
  return {
    'aria-invalid': erreur ? true : undefined,
    'aria-describedby': erreur ? `${id}-erreur` : aide ? `${id}-aide` : undefined,
  };
}

export function Input({ libelle, aide, erreur, required, className = '', ...props }) {
  const id = useId();

  return (
    <EnveloppeChamp id={id} libelle={libelle} aide={aide} erreur={erreur} requis={required}>
      <input
        id={id}
        required={required}
        className={`${classesChamp} ${className}`}
        {...attributsAccessibles(id, erreur, aide)}
        {...props}
      />
    </EnveloppeChamp>
  );
}

export function Select({ libelle, aide, erreur, required, options, placeholder, className = '', ...props }) {
  const id = useId();

  return (
    <EnveloppeChamp id={id} libelle={libelle} aide={aide} erreur={erreur} requis={required}>
      <select
        id={id}
        required={required}
        className={`${classesChamp} ${className}`}
        {...attributsAccessibles(id, erreur, aide)}
        {...props}
      >
        {placeholder !== undefined ? <option value="">{placeholder}</option> : null}
        {options.map((option) => (
          <option key={option.valeur} value={option.valeur}>
            {option.libelle}
          </option>
        ))}
      </select>
    </EnveloppeChamp>
  );
}

export function Textarea({ libelle, aide, erreur, required, className = '', ...props }) {
  const id = useId();

  return (
    <EnveloppeChamp id={id} libelle={libelle} aide={aide} erreur={erreur} requis={required}>
      <textarea
        id={id}
        required={required}
        className={`${classesChamp} ${className}`}
        {...attributsAccessibles(id, erreur, aide)}
        {...props}
      />
    </EnveloppeChamp>
  );
}

/**
 * Tableau lisible : en-tête collant, lignes zébrées au survol, défilement
 * horizontal sur mobile. `colonnes` : [{ cle, libelle, rendu?, alignement? }].
 */
export function Table({ colonnes, lignes, cleLigne = (ligne) => ligne.id, legende, vide = TEXTES_UI.vide }) {
  if (!lignes.length) {
    return <EmptyState compact titre={vide} />;
  }

  return (
    <div className="overflow-x-auto rounded-xl border border-encre-100">
      <table className={classesTableau}>
        {legende ? <caption className="sr-only">{legende}</caption> : null}
        <thead>
          <tr>
            {colonnes.map((colonne) => (
              <th
                key={colonne.cle}
                scope="col"
                className={`${classesTh} ${colonne.alignement === 'droite' ? 'text-right' : ''}`}
              >
                {colonne.libelle}
              </th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-encre-100 bg-white">
          {lignes.map((ligne) => (
            <tr key={cleLigne(ligne)} className="transition hover:bg-souk-50/50">
              {colonnes.map((colonne) => (
                <td
                  key={colonne.cle}
                  className={`${classesTd} ${colonne.alignement === 'droite' ? 'text-right tabular-nums' : ''}`}
                >
                  {colonne.rendu ? colonne.rendu(ligne) : ligne[colonne.cle]}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

const SELECTEUR_FOCUSABLE =
  'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * Fenêtre modale accessible : le focus entre, reste piégé dans la fenêtre
 * (Tab / Maj+Tab) puis revient au déclencheur. Échap et le fond ferment, sauf
 * si `fermable` vaut false (décision obligatoire : offre de course, alerte).
 * `role="alertdialog"` pour une alerte qui demande une réponse.
 */
export function Modal({ ouvert, titre, description, onFermer, children, pied, fermable = true, role = 'dialog', taille = 'max-w-lg' }) {
  const idTitre = useId();
  const idDescription = useId();
  const boite = useRef(null);
  const fermer = useRef(onFermer);
  fermer.current = onFermer;

  useEffect(() => {
    if (!ouvert) {
      return undefined;
    }

    const precedent = document.activeElement;
    const premier = boite.current?.querySelector(
      'input, select, textarea, button:not([data-fermer]):not([disabled]), [href], [tabindex]:not([tabindex="-1"])',
    );
    (premier ?? boite.current)?.focus();

    const touche = (evenement) => {
      if (evenement.key === 'Escape' && fermable) {
        fermer.current?.();
        return;
      }

      if (evenement.key !== 'Tab' || !boite.current) {
        return;
      }

      const focusables = [...boite.current.querySelectorAll(SELECTEUR_FOCUSABLE)];

      if (focusables.length === 0) {
        evenement.preventDefault();
        boite.current.focus();
        return;
      }

      const debut = focusables[0];
      const fin = focusables[focusables.length - 1];

      if (evenement.shiftKey && (document.activeElement === debut || document.activeElement === boite.current)) {
        evenement.preventDefault();
        fin.focus();
      } else if (!evenement.shiftKey && document.activeElement === fin) {
        evenement.preventDefault();
        debut.focus();
      } else if (!boite.current.contains(document.activeElement)) {
        evenement.preventDefault();
        debut.focus();
      }
    };
    document.addEventListener('keydown', touche);
    document.body.style.overflow = 'hidden';

    return () => {
      document.removeEventListener('keydown', touche);
      document.body.style.overflow = '';
      precedent?.focus?.();
    };
  }, [ouvert, fermable]);

  if (!ouvert) {
    return null;
  }

  return (
    <div className="fixed inset-0 z-[70] flex items-end justify-center p-0 sm:items-center sm:p-4">
      <div aria-hidden="true" onClick={fermable ? onFermer : undefined} className="absolute inset-0 animate-fondu bg-encre-900/45 backdrop-blur-sm" />
      <div
        ref={boite}
        role={role}
        aria-modal="true"
        aria-labelledby={idTitre}
        aria-describedby={description ? idDescription : undefined}
        tabIndex={-1}
        className={`relative max-h-[92vh] w-full ${taille} animate-monter overflow-y-auto rounded-t-2xl bg-white p-6 shadow-flottante outline-none sm:rounded-2xl`}
      >
        <div className="mb-4 flex items-start justify-between gap-4">
          <div>
            <h2 id={idTitre} className="font-display text-xl font-semibold">{titre}</h2>
            {description ? <p id={idDescription} className="mt-1 text-sm text-encre-600">{description}</p> : null}
          </div>
          {fermable ? (
            <button
              type="button"
              data-fermer
              onClick={onFermer}
              aria-label={TEXTES_UI.fermer}
              className="rounded-lg p-1.5 text-encre-500 transition hover:bg-encre-100 hover:text-encre-800"
            >
              <X aria-hidden="true" className="h-5 w-5" />
            </button>
          ) : null}
        </div>
        {children}
        {pied ? <div className="mt-6 flex flex-wrap justify-end gap-2">{pied}</div> : null}
      </div>
    </div>
  );
}

/** Un toast affiché par le ToastProvider (src/context/ToastContext.jsx). */
export function Toast({ ton = 'succes', message, onFermer }) {
  const Icone = ICONE_TON[ton];

  return (
    <div
      role={ton === 'danger' ? 'alert' : 'status'}
      className={`pointer-events-auto flex w-full max-w-sm animate-monter items-start gap-3 rounded-xl bg-white px-4 py-3 text-sm shadow-flottante ring-1 ring-inset ${CLASSES_TON[ton]}`}
    >
      <Icone aria-hidden="true" className="mt-0.5 h-4 w-4 shrink-0" />
      <p className="flex-1 font-medium">{message}</p>
      <button type="button" onClick={onFermer} aria-label={TEXTES_UI.fermer} className="rounded p-0.5 opacity-70 hover:opacity-100">
        <X aria-hidden="true" className="h-4 w-4" />
      </button>
    </div>
  );
}

const TON_ICONE_STAT = {
  souk: 'bg-souk-50 text-souk-700',
  agrume: 'bg-agrume-50 text-agrume-700',
  ardoise: 'bg-ardoise-50 text-ardoise-700',
  safran: 'bg-safran-50 text-safran-800',
  tomate: 'bg-tomate-50 text-tomate-700',
  terre: 'bg-terre-50 text-terre-700',
};

/**
 * Indicateur : valeur déjà formatée + variation en % (null = non calculable).
 * `inverse` : une hausse est une mauvaise nouvelle (réclamations, alertes…).
 */
export function StatCard({ libelle, valeur, variation = null, libelleVariation, icone: Icone, ton = 'souk', aide, chargement = false }) {
  const hausse = variation !== null && variation > 0;
  const baisse = variation !== null && variation < 0;
  const FlecheVariation = hausse ? ArrowUpRight : baisse ? ArrowDownRight : Minus;

  return (
    <div className="min-w-0 rounded-2xl border border-encre-200/70 bg-white p-5 shadow-carte">
      <div className="flex items-start justify-between gap-3">
        <p className="text-sm font-medium text-encre-600">{libelle}</p>
        {Icone ? (
          <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl ${TON_ICONE_STAT[ton]}`}>
            <Icone aria-hidden="true" className="h-[18px] w-[18px]" />
          </span>
        ) : null}
      </div>
      {chargement ? (
        <Skeleton className="mt-2 h-8 w-28" />
      ) : (
        <p className="mt-1 font-display text-3xl font-semibold tabular-nums text-encre-900">{valeur}</p>
      )}
      <div className="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
        {!chargement && variation !== null ? (
          <span
            className={`inline-flex items-center gap-0.5 rounded-full px-1.5 py-0.5 font-semibold ${
              hausse ? 'bg-souk-50 text-souk-800' : baisse ? 'bg-tomate-50 text-tomate-700' : 'bg-encre-100 text-encre-700'
            }`}
          >
            <FlecheVariation aria-hidden="true" className="h-3.5 w-3.5" />
            {`${variation > 0 ? '+' : ''}${Math.round(variation)} %`}
          </span>
        ) : null}
        {libelleVariation && variation !== null ? <span className="text-encre-500">{libelleVariation}</span> : null}
        {aide ? <span className="text-encre-500">{aide}</span> : null}
      </div>
    </div>
  );
}

/**
 * Carte de graphique : gère chargement (skeleton), vide et erreur (Réessayer).
 * `resume` décrit le graphique pour les lecteurs d'écran.
 */
export function ChartCard({ titre, description, chargement, erreur, vide, onReessayer, hauteur = 280, resume, actions, className = '', children }) {
  let contenu;

  if (chargement) {
    contenu = (
      <div role="status" aria-label={TEXTES_UI.chargementGraphique} className="flex h-full flex-col gap-3">
        <Skeleton className="h-4 w-1/3" />
        <Skeleton className="w-full flex-1 rounded-xl" />
      </div>
    );
  } else if (erreur) {
    contenu = (
      <div role="alert" className="flex h-full flex-col items-center justify-center gap-3 rounded-xl bg-tomate-50/60 px-4 text-center">
        <AlertTriangle aria-hidden="true" className="h-6 w-6 text-tomate-600" />
        <p className="max-w-sm text-sm text-tomate-700">{erreur}</p>
        {onReessayer ? (
          <Button variante="secondaire" icone={RefreshCw} onClick={onReessayer}>
            {TEXTES_UI.reessayer}
          </Button>
        ) : null}
      </div>
    );
  } else if (vide) {
    contenu = <div className="flex h-full items-center"><div className="w-full"><EmptyState compact /></div></div>;
  } else {
    contenu = (
      <figure className="h-full" aria-label={resume ?? titre}>
        {children}
      </figure>
    );
  }

  return (
    <Card titre={titre} description={description} actions={actions} className={className}>
      <div style={{ height: hauteur }}>{contenu}</div>
    </Card>
  );
}

/** En-tête d'une page d'espace : titre en Fraunces, description, actions. */
export function EnTetePage({ titre, description, actions }) {
  return (
    <div className="flex flex-wrap items-end justify-between gap-4">
      <div className="min-w-0">
        <h1 className="font-display text-3xl font-semibold sm:text-4xl">{titre}</h1>
        {description ? <p className="mt-1.5 max-w-2xl text-sm text-encre-600 sm:text-base">{description}</p> : null}
      </div>
      {actions ? <div className="flex flex-wrap gap-2">{actions}</div> : null}
    </div>
  );
}
