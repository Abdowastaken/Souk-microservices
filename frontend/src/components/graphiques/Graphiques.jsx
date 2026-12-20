import {
  Area,
  AreaChart,
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  Legend,
  Pie,
  PieChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { usePaletteGraphe } from '../../hooks/usePaletteGraphe';
import { formaterCompact, formaterMois, formaterNombre } from '../../i18n/libelles';

/*
 * Graphiques recharts de la charte. Ils n'affichent que les données reçues
 * en props (issues des endpoints de statistiques) : aucun jeu de données ici.
 * Chaque graphique est doublé d'un tableau réservé aux lecteurs d'écran.
 */

const formatParDefaut = (valeur) => formaterNombre(valeur);

/** Sur les axes, les montants restent courts : « 14 k » plutôt que « 14.321 DH ». */
function axeCompact(format) {
  return format === formatParDefaut ? format : (valeur) => formaterCompact(valeur);
}

function TableAccessible({ donnees, cleX, series, format, formatX }) {
  return (
    <table className="sr-only">
      <thead>
        <tr>
          <th scope="col">{cleX}</th>
          {series.map((serie) => (
            <th key={serie.cle} scope="col">{serie.nom}</th>
          ))}
        </tr>
      </thead>
      <tbody>
        {donnees.map((ligne) => (
          <tr key={ligne[cleX]}>
            <th scope="row">{formatX(ligne[cleX])}</th>
            {series.map((serie) => (
              <td key={serie.cle}>{format(ligne[serie.cle])}</td>
            ))}
          </tr>
        ))}
      </tbody>
    </table>
  );
}

function InfoBulle({ active, payload, label, format, formatX }) {
  if (!active || !payload?.length) {
    return null;
  }

  return (
    <div className="rounded-xl border border-encre-200 bg-white px-3 py-2 text-xs shadow-flottante">
      {label !== undefined ? <p className="mb-1 font-semibold text-encre-900">{formatX(label)}</p> : null}
      {payload.map((entree) => (
        <p key={entree.dataKey ?? entree.name} className="flex items-center gap-2 text-encre-700">
          <span aria-hidden="true" className="h-2.5 w-2.5 rounded-full" style={{ background: entree.color ?? entree.payload?.fill }} />
          {entree.name} : <span className="font-semibold tabular-nums text-encre-900">{format(entree.value)}</span>
        </p>
      ))}
    </div>
  );
}

function axes(palette, { horizontal, format, formatX, largeurEtiquette, mensuel = false }) {
  const style = { fontSize: 12, fill: palette.texte };
  // Mois : recharts saute des libellés si la place manque (mobile) ; catégories : tous affichés.
  const espacement = mensuel ? { interval: 'preserveStartEnd', minTickGap: 12 } : { interval: 0 };
  const axeCategories = { dataKey: 'libelle', tick: style, tickLine: false, axisLine: false, tickFormatter: formatX, ...espacement };
  const axeValeurs = { tick: style, tickLine: false, axisLine: false, tickFormatter: format, allowDecimals: false };

  return horizontal
    ? [<XAxis key="x" type="number" {...axeValeurs} />, <YAxis key="y" type="category" width={largeurEtiquette} {...axeCategories} />]
    : [<XAxis key="x" {...axeCategories} />, <YAxis key="y" width={56} {...axeValeurs} />];
}

/** Barres verticales ou horizontales ; `series` : [{ cle, nom }]. */
export function GrapheBarres({
  donnees,
  series,
  horizontal = false,
  empile = false,
  mensuel = false,
  format = formatParDefaut,
  formatAxe,
  largeurEtiquette = 110,
}) {
  const palette = usePaletteGraphe();
  const formatX = mensuel ? (cle) => formaterMois(cle) : (cle) => cle;

  return (
    <>
      <ResponsiveContainer width="100%" height="100%">
        <BarChart data={donnees} layout={horizontal ? 'vertical' : 'horizontal'} margin={{ top: 8, right: 12, bottom: 0, left: 0 }}>
          <CartesianGrid stroke={palette.grille} vertical={horizontal} horizontal={!horizontal} />
          {axes(palette, { horizontal, format: formatAxe ?? axeCompact(format), formatX, largeurEtiquette, mensuel })}
          <Tooltip cursor={{ fill: palette.grille, opacity: 0.4 }} content={<InfoBulle format={format} formatX={formatX} />} />
          {series.length > 1 ? <Legend iconType="circle" wrapperStyle={{ fontSize: 12 }} /> : null}
          {series.map((serie, index) => (
            <Bar
              key={serie.cle}
              dataKey={serie.cle}
              name={serie.nom}
              stackId={empile ? 'pile' : undefined}
              fill={palette.serie[(serie.couleur ?? index) % palette.serie.length]}
              radius={empile ? 0 : horizontal ? [0, 6, 6, 0] : [6, 6, 0, 0]}
              maxBarSize={44}
              isAnimationActive={!mouvementReduit()}
            />
          ))}
        </BarChart>
      </ResponsiveContainer>
      <TableAccessible donnees={donnees} cleX="libelle" series={series} format={format} formatX={formatX} />
    </>
  );
}

/** Courbe(s) remplie(s), pour les évolutions mensuelles. */
export function GrapheCourbe({ donnees, series, format = formatParDefaut }) {
  const palette = usePaletteGraphe();
  const formatX = (cle) => formaterMois(cle);

  return (
    <>
      <ResponsiveContainer width="100%" height="100%">
        <AreaChart data={donnees} margin={{ top: 8, right: 12, bottom: 0, left: 0 }}>
          <defs>
            {series.map((serie, index) => (
              <linearGradient key={serie.cle} id={`degrade-${serie.cle}`} x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stopColor={palette.serie[(serie.couleur ?? index) % palette.serie.length]} stopOpacity={0.28} />
                <stop offset="100%" stopColor={palette.serie[(serie.couleur ?? index) % palette.serie.length]} stopOpacity={0} />
              </linearGradient>
            ))}
          </defs>
          <CartesianGrid stroke={palette.grille} vertical={false} />
          {axes(palette, { horizontal: false, format: axeCompact(format), formatX, mensuel: true })}
          <Tooltip content={<InfoBulle format={format} formatX={formatX} />} />
          {series.length > 1 ? <Legend iconType="circle" wrapperStyle={{ fontSize: 12 }} /> : null}
          {series.map((serie, index) => {
            const couleur = palette.serie[(serie.couleur ?? index) % palette.serie.length];

            return (
              <Area
                key={serie.cle}
                type="monotone"
                dataKey={serie.cle}
                name={serie.nom}
                stroke={couleur}
                strokeWidth={2.5}
                fill={`url(#degrade-${serie.cle})`}
                dot={{ r: 3, fill: couleur, strokeWidth: 0 }}
                activeDot={{ r: 5 }}
                isAnimationActive={!mouvementReduit()}
              />
            );
          })}
        </AreaChart>
      </ResponsiveContainer>
      <TableAccessible donnees={donnees} cleX="libelle" series={series} format={format} formatX={formatX} />
    </>
  );
}

/** Anneau de répartition ; `donnees` : [{ libelle, valeur }]. */
export function GrapheDonut({ donnees, nom = 'Total', format = formatParDefaut }) {
  const palette = usePaletteGraphe();
  const visibles = donnees.filter((point) => Number(point.valeur) > 0);
  const total = visibles.reduce((somme, point) => somme + Number(point.valeur), 0);

  return (
    <>
      <div className="relative h-full">
        <ResponsiveContainer width="100%" height="100%">
          <PieChart>
            <Pie
              data={visibles}
              dataKey="valeur"
              nameKey="libelle"
              innerRadius="58%"
              outerRadius="85%"
              paddingAngle={2}
              stroke="none"
              isAnimationActive={!mouvementReduit()}
            >
              {visibles.map((point, index) => (
                <Cell key={point.libelle} fill={palette.serie[index % palette.serie.length]} />
              ))}
            </Pie>
            <Tooltip content={<InfoBulle format={format} formatX={(x) => x} />} />
            <Legend iconType="circle" layout="horizontal" verticalAlign="bottom" wrapperStyle={{ fontSize: 12 }} />
          </PieChart>
        </ResponsiveContainer>
        <div aria-hidden="true" className="pointer-events-none absolute inset-x-0 top-[38%] text-center">
          <p className="font-display text-2xl font-semibold tabular-nums text-encre-900">{format(total)}</p>
          <p className="text-xs text-encre-500">{nom}</p>
        </div>
      </div>
      <TableAccessible donnees={visibles} cleX="libelle" series={[{ cle: 'valeur', nom }]} format={format} formatX={(x) => x} />
    </>
  );
}

function mouvementReduit() {
  return typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
}
