/**
 * Classes partagées de la charte (SOUK-34). Les sections existantes les
 * utilisent directement : changer une classe ici restyle toute l'application.
 * Aucune couleur en hexadécimal : uniquement les tokens de theme.css.
 */

export const classesLibelle = 'block text-sm font-medium text-encre-700';

export const classesChamp =
  'mt-1.5 block w-full rounded-xl border border-encre-200 bg-white px-3.5 py-2.5 text-sm text-encre-900 shadow-sm outline-none transition placeholder:text-encre-500 hover:border-encre-300 focus:border-souk-500 focus:ring-4 focus:ring-souk-100 disabled:cursor-not-allowed disabled:bg-encre-50 aria-[invalid=true]:border-tomate-500 aria-[invalid=true]:ring-tomate-100';

export const classesChampCompact =
  'block w-full rounded-lg border border-encre-200 bg-white px-2.5 py-1.5 text-sm text-encre-900 outline-none transition focus:border-souk-500 focus:ring-4 focus:ring-souk-100';

const baseBouton =
  'inline-flex items-center justify-center gap-2 rounded-xl text-sm font-semibold transition duration-150 focus:outline-none focus-visible:ring-4 disabled:cursor-not-allowed disabled:opacity-60 motion-safe:active:scale-[0.98]';

export const classesBoutonPrimaire = `${baseBouton} bg-souk-600 px-5 py-2.5 text-white shadow-sm hover:bg-souk-700 focus-visible:ring-souk-200`;

export const classesBoutonAccent = `${baseBouton} bg-agrume-500 px-5 py-2.5 text-encre-900 shadow-sm hover:bg-agrume-400 focus-visible:ring-agrume-200`;

export const classesBoutonSecondaire = `${baseBouton} border border-encre-200 bg-white px-4 py-2.5 text-encre-800 hover:border-encre-300 hover:bg-encre-50 focus-visible:ring-souk-100`;

export const classesBoutonFantome = `${baseBouton} px-3 py-2 text-encre-700 hover:bg-encre-100 focus-visible:ring-souk-100`;

export const classesBoutonDanger = `${baseBouton} border border-tomate-200 bg-tomate-50 px-4 py-2.5 text-tomate-700 hover:bg-tomate-100 focus-visible:ring-tomate-100`;

export const classesBoutonLien =
  'rounded text-sm font-semibold text-souk-700 underline-offset-4 transition hover:text-souk-900 hover:underline';

export const classesTableau = 'min-w-full divide-y divide-encre-100 text-sm';

export const classesTh =
  'whitespace-nowrap bg-encre-50/80 px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-encre-600 first:rounded-tl-xl last:rounded-tr-xl';

export const classesTd = 'whitespace-nowrap px-4 py-3 text-encre-700';

export const classesCarte =
  'rounded-2xl border border-encre-200/70 bg-white p-5 shadow-carte sm:p-6';

export const classesSousCarte = 'rounded-xl border border-encre-200/70 bg-kraft/40 p-4';

/** Tons sémantiques : partagés par Badge, Alerte et Toast. */
export const CLASSES_TON = {
  neutre: 'bg-encre-100 text-encre-700 ring-encre-200',
  succes: 'bg-souk-50 text-souk-800 ring-souk-200',
  alerte: 'bg-safran-50 text-safran-800 ring-safran-200',
  danger: 'bg-tomate-50 text-tomate-700 ring-tomate-200',
  info: 'bg-ardoise-50 text-ardoise-700 ring-ardoise-200',
  accent: 'bg-agrume-50 text-agrume-800 ring-agrume-200',
};
