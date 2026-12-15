import { useId, useState } from 'react';
import {
  Area,
  AreaChart,
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  ComposedChart,
  Legend,
  Line,
  Pie,
  PieChart,
  PolarAngleAxis,
  PolarGrid,
  PolarRadiusAxis,
  RadialBar,
  RadialBarChart,
  Radar,
  RadarChart,
  ReferenceLine,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { Compteur } from '../Reveal';
import { Carte } from '../ui';
import { useDansVue } from '../../hooks/useDansVue';
import { PERIODES, formaterCompact, formaterEntier, formaterPourcent } from '../../lib/analytique';
import { COULEURS, SERIE } from './palette';
import { Icone } from './Icones';

const STYLE_AXE = { fontSize: 11, fill: COULEURS.texte };

/** Monte le graphique seulement quand il devient visible : l'animation se joue au défilement. */
function Montage({ hauteur, children }) {
  const [ref, vu] = useDansVue({ seuil: 0.2, marge: '0px 0px -4% 0px' });

  return (
    <div ref={ref} style={{ height: hauteur }} className="w-full">
      {vu ? children : null}
    </div>
  );
}

function InfoBulle({ active, payload, label, format }) {
  if (!active || !payload?.length) {
    return null;
  }

  return (
    <div className="rounded-lg border border-encre-200 bg-white/95 px-3 py-2 text-xs shadow-carte backdrop-blur">
      {label !== undefined && label !== '' ? (
        <p className="mb-1 font-semibold text-souk-900">{label}</p>
      ) : null}
      {payload.map((p) => (
        <p key={`${p.dataKey}-${p.name}`} className="flex items-center gap-2 text-encre-700">
          <span
            className="h-2 w-2 rounded-full"
            style={{ background: p.color ?? p.payload?.couleur ?? p.payload?.fill }}
          />
          {p.name}
          <strong className="ml-auto pl-3 text-encre-900">
            {format ? format(p.value, p.dataKey, p) : formaterEntier(p.value)}
          </strong>
        </p>
      ))}
    </div>
  );
}

/** Carte standard d'un graphique : titre, description, actions, hauteur fixe. */
export function CarteGraphique({ titre, description, actions, hauteur = 280, delai = 0, className = '', children }) {
  return (
    <Carte titre={titre} description={description} actions={actions} delai={delai} className={className}>
      <Montage hauteur={hauteur}>{children}</Montage>
    </Carte>
  );
}

/** Tuile d'indicateur : valeur animée, variation vs période précédente, mini-courbe. */
export function Kpi({
  libelle,
  valeur,
  format = formaterEntier,
  decimales = 0,
  delta = null,
  deltaInverse = false,
  aide,
  icone = 'tendance',
  couleur = COULEURS.vert,
  serie,
  cleSerie,
  delai = 0,
}) {
  const [ref, vu] = useDansVue();
  const idDegrade = `spark${useId().replace(/[^a-zA-Z0-9]/g, '')}`;
  const positif = delta !== null && (deltaInverse ? delta < 0 : delta > 0);
  const negatif = delta !== null && (deltaInverse ? delta > 0 : delta < 0);

  return (
    <div
      ref={ref}
      style={{ '--d': `${delai}ms` }}
      className={`reveal ${vu ? 'visible' : ''} group relative overflow-hidden rounded-xl border border-encre-200/80 bg-white/90 p-4 shadow-carte transition hover:-translate-y-0.5 hover:shadow-lg`}
    >
      <span className="absolute inset-y-0 left-0 w-1" style={{ background: couleur }} />
      <div className="flex items-start justify-between gap-2">
        <p className="text-[11px] font-semibold uppercase tracking-wider text-encre-500">{libelle}</p>
        <span
          className="flex h-8 w-8 items-center justify-center rounded-lg"
          style={{ background: `${couleur}1f`, color: couleur }}
        >
          <Icone nom={icone} className="h-4 w-4" />
        </span>
      </div>
      <p className="mt-2 font-display text-3xl font-extrabold leading-none text-souk-900">
        <Compteur valeur={valeur} format={format} decimales={decimales} />
      </p>
      <div className="mt-2 flex items-center gap-2 text-xs">
        {delta !== null ? (
          <span
            className={`inline-flex items-center rounded-full px-1.5 py-0.5 font-bold ${
              positif ? 'bg-souk-100 text-souk-800' : negatif ? 'bg-red-50 text-red-700' : 'bg-encre-100 text-encre-600'
            }`}
          >
            {delta > 0 ? '▲' : delta < 0 ? '▼' : '■'} {formaterPourcent(Math.abs(delta), 0)}
          </span>
        ) : null}
        {aide ? <span className="truncate text-encre-500">{aide}</span> : null}
      </div>
      {serie?.length ? (
        <div className="mt-3 h-10">
          {vu ? (
            <ResponsiveContainer width="100%" height="100%">
              <AreaChart data={serie} margin={{ top: 2, right: 0, bottom: 0, left: 0 }}>
                <defs>
                  <linearGradient id={idDegrade} x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stopColor={couleur} stopOpacity={0.35} />
                    <stop offset="100%" stopColor={couleur} stopOpacity={0} />
                  </linearGradient>
                </defs>
                <Area
                  type="monotone"
                  dataKey={cleSerie}
                  stroke={couleur}
                  strokeWidth={2}
                  fill={`url(#${idDegrade})`}
                  isAnimationActive
                  animationDuration={1100}
                />
              </AreaChart>
            </ResponsiveContainer>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

/** Aires empilées ou superposées sur l'axe du temps. */
export function GrapheSurface({ donnees, cleX = 'libelle', series, format, empile = false }) {
  const prefixe = `aire${useId().replace(/[^a-zA-Z0-9]/g, '')}`;

  return (
    <ResponsiveContainer width="100%" height="100%">
      <AreaChart data={donnees} margin={{ top: 8, right: 8, bottom: 0, left: -8 }}>
        <defs>
          {series.map((s, i) => (
            <linearGradient key={s.cle} id={`${prefixe}-${s.cle}`} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor={s.couleur ?? SERIE[i]} stopOpacity={0.45} />
              <stop offset="100%" stopColor={s.couleur ?? SERIE[i]} stopOpacity={0.02} />
            </linearGradient>
          ))}
        </defs>
        <CartesianGrid stroke={COULEURS.grille} strokeDasharray="3 4" vertical={false} />
        <XAxis dataKey={cleX} tick={STYLE_AXE} tickLine={false} axisLine={false} minTickGap={18} />
        <YAxis tick={STYLE_AXE} tickLine={false} axisLine={false} tickFormatter={formaterCompact} width={46} />
        <Tooltip content={<InfoBulle format={format} />} cursor={{ stroke: COULEURS.encre, strokeDasharray: '3 3' }} />
        {series.length > 1 ? <Legend iconType="circle" wrapperStyle={{ fontSize: 12 }} /> : null}
        {series.map((s, i) => (
          <Area
            key={s.cle}
            type="monotone"
            dataKey={s.cle}
            name={s.nom}
            stackId={empile ? 'pile' : undefined}
            stroke={s.couleur ?? SERIE[i]}
            strokeWidth={2.2}
            fill={`url(#${prefixe}-${s.cle})`}
            animationDuration={1200}
            activeDot={{ r: 4 }}
          />
        ))}
      </AreaChart>
    </ResponsiveContainer>
  );
}

/** Barres + courbe sur deux axes (ex. chiffre d'affaires et nombre de commandes). */
export function GrapheCombine({ donnees, cleX = 'libelle', barres, courbe, formatBarre, formatCourbe }) {
  return (
    <ResponsiveContainer width="100%" height="100%">
      <ComposedChart data={donnees} margin={{ top: 8, right: 0, bottom: 0, left: -8 }}>
        <CartesianGrid stroke={COULEURS.grille} strokeDasharray="3 4" vertical={false} />
        <XAxis dataKey={cleX} tick={STYLE_AXE} tickLine={false} axisLine={false} minTickGap={18} />
        <YAxis yAxisId="g" tick={STYLE_AXE} tickLine={false} axisLine={false} tickFormatter={formaterCompact} width={46} />
        <YAxis yAxisId="d" orientation="right" tick={STYLE_AXE} tickLine={false} axisLine={false} allowDecimals={false} width={32} />
        <Tooltip
          content={
            <InfoBulle
              format={(valeur, cle) => (cle === courbe.cle ? (formatCourbe ?? formaterEntier)(valeur) : (formatBarre ?? formaterEntier)(valeur))}
            />
          }
        />
        <Legend iconType="circle" wrapperStyle={{ fontSize: 12 }} />
        <Bar yAxisId="g" dataKey={barres.cle} name={barres.nom} fill={barres.couleur ?? COULEURS.vertClair} radius={[5, 5, 0, 0]} animationDuration={1000} />
        <Line
          yAxisId="d"
          type="monotone"
          dataKey={courbe.cle}
          name={courbe.nom}
          stroke={courbe.couleur ?? COULEURS.orange}
          strokeWidth={2.4}
          dot={{ r: 3, strokeWidth: 0, fill: courbe.couleur ?? COULEURS.orange }}
          animationDuration={1300}
        />
      </ComposedChart>
    </ResponsiveContainer>
  );
}

/** Barres verticales ou horizontales, empilées ou groupées. */
export function GrapheBarres({
  donnees,
  cleX = 'libelle',
  series,
  horizontal = false,
  empile = false,
  format,
  ligneRef,
  couleurParLigne,
  largeurEtiquette = 110,
}) {
  return (
    <ResponsiveContainer width="100%" height="100%">
      <BarChart
        data={donnees}
        layout={horizontal ? 'vertical' : 'horizontal'}
        margin={{ top: 8, right: horizontal ? 16 : 0, bottom: 0, left: horizontal ? 0 : -8 }}
        barCategoryGap={horizontal ? '22%' : '18%'}
      >
        <CartesianGrid stroke={COULEURS.grille} strokeDasharray="3 4" vertical={horizontal} horizontal={!horizontal} />
        {horizontal ? (
          <>
            <XAxis type="number" tick={STYLE_AXE} tickLine={false} axisLine={false} tickFormatter={formaterCompact} />
            <YAxis type="category" dataKey={cleX} tick={STYLE_AXE} tickLine={false} axisLine={false} width={largeurEtiquette} />
          </>
        ) : (
          <>
            <XAxis dataKey={cleX} tick={STYLE_AXE} tickLine={false} axisLine={false} interval={donnees.length <= 8 ? 0 : 'preserveStartEnd'} minTickGap={10} tickFormatter={(v) => (typeof v === 'string' && v.length > 13 ? `${v.slice(0, 12)}…` : v)} />
            <YAxis tick={STYLE_AXE} tickLine={false} axisLine={false} tickFormatter={formaterCompact} width={46} />
          </>
        )}
        <Tooltip content={<InfoBulle format={format} />} cursor={{ fill: 'rgba(95,154,51,0.08)' }} />
        {series.length > 1 ? <Legend iconType="circle" wrapperStyle={{ fontSize: 12 }} /> : null}
        {ligneRef ? (
          <ReferenceLine
            {...(horizontal ? { x: ligneRef.valeur } : { y: ligneRef.valeur })}
            stroke={COULEURS.tomate}
            strokeDasharray="5 4"
            label={{ value: ligneRef.libelle, fill: COULEURS.tomate, fontSize: 11, position: 'insideTopRight' }}
          />
        ) : null}
        {series.map((s, i) => (
          <Bar
            key={s.cle}
            dataKey={s.cle}
            name={s.nom}
            stackId={empile ? 'pile' : undefined}
            fill={s.couleur ?? SERIE[i]}
            radius={empile ? 0 : horizontal ? [0, 6, 6, 0] : [6, 6, 0, 0]}
            animationDuration={1000}
          >
            {couleurParLigne
              ? donnees.map((ligne, j) => <Cell key={j} fill={couleurParLigne(ligne, j)} />)
              : null}
          </Bar>
        ))}
      </BarChart>
    </ResponsiveContainer>
  );
}

/**
 * Anneau interactif : cliquer une part (ou sa ligne de légende) la sélectionne,
 * comme un segment dans Power BI. Le parent filtre ses tableaux avec `selection`.
 */
export function GrapheDonut({ donnees, centre, selection, onSelection, format = formaterEntier }) {
  const total = donnees.reduce((somme, d) => somme + d.valeur, 0);
  const [survol, setSurvol] = useState(null);

  function basculer(cle) {
    onSelection?.(selection === cle ? null : cle);
  }

  return (
    <div className="flex h-full flex-col items-center gap-4 sm:flex-row">
      <div className="relative h-full min-h-[180px] w-full shrink-0 sm:w-[46%]">
        <ResponsiveContainer width="100%" height="100%">
          <PieChart>
            <Pie
              data={donnees}
              dataKey="valeur"
              nameKey="nom"
              innerRadius="62%"
              outerRadius="92%"
              paddingAngle={donnees.length > 1 ? 2 : 0}
              stroke="none"
              animationDuration={1100}
              onClick={(d) => basculer(d.cle ?? d.payload?.cle)}
              onMouseEnter={(_, i) => setSurvol(i)}
              onMouseLeave={() => setSurvol(null)}
              cursor={onSelection ? 'pointer' : 'default'}
            >
              {donnees.map((d, i) => (
                <Cell
                  key={d.cle}
                  fill={d.couleur ?? SERIE[i % SERIE.length]}
                  fillOpacity={selection && selection !== d.cle ? 0.25 : survol === null || survol === i ? 1 : 0.7}
                />
              ))}
            </Pie>
            <Tooltip content={<InfoBulle format={format} />} />
          </PieChart>
        </ResponsiveContainer>
        {centre ? (
          <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
            <span className="font-display text-2xl font-extrabold text-souk-900">
              {centre.valeur ?? formaterEntier(total)}
            </span>
            <span className="text-[10px] font-semibold uppercase tracking-wider text-encre-500">{centre.libelle}</span>
          </div>
        ) : null}
      </div>

      <ul className="w-full min-w-0 flex-1 space-y-1 self-center text-[13px]">
        {donnees.map((d, i) => (
          <li key={d.cle}>
            <button
              type="button"
              onClick={() => basculer(d.cle)}
              disabled={!onSelection}
              aria-pressed={selection === d.cle}
              className={`flex w-full items-center gap-2 rounded-md px-2 py-1 text-left transition ${
                selection === d.cle ? 'bg-souk-50 ring-1 ring-souk-300' : 'hover:bg-encre-50'
              } ${selection && selection !== d.cle ? 'opacity-50' : ''}`}
            >
              <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: d.couleur ?? SERIE[i % SERIE.length] }} />
              <span className="truncate text-encre-700">{d.nom}</span>
              <span className="ml-auto pl-2 font-semibold text-encre-900">{format(d.valeur)}</span>
              <span className="w-10 text-right text-xs text-encre-500">
                {total ? Math.round((d.valeur / total) * 100) : 0} %
              </span>
            </button>
          </li>
        ))}
      </ul>
    </div>
  );
}

/** Demi-jauge : taux d'acceptation, recouvrement des loyers, remplissage… */
export function Jauge({ valeur, max = 100, libelle, couleur, format }) {
  const ratio = Math.max(0, Math.min(1, max ? valeur / max : 0));
  const teinte = couleur ?? (ratio >= 0.75 ? COULEURS.vert : ratio >= 0.4 ? COULEURS.ambre : COULEURS.tomate);

  return (
    <div className="relative h-full w-full">
      <ResponsiveContainer width="100%" height="100%">
        <RadialBarChart
          data={[{ nom: libelle, valeur: ratio * 100 }]}
          startAngle={200}
          endAngle={-20}
          innerRadius="72%"
          outerRadius="100%"
          cy="62%"
        >
          <PolarAngleAxis type="number" domain={[0, 100]} tick={false} />
          <RadialBar dataKey="valeur" cornerRadius={12} fill={teinte} background={{ fill: COULEURS.grille }} animationDuration={1300} />
        </RadialBarChart>
      </ResponsiveContainer>
      <div className="pointer-events-none absolute inset-x-0 top-[40%] text-center">
        <p className="font-display text-3xl font-extrabold text-souk-900">
          {format ? format(valeur) : formaterPourcent(ratio * 100)}
        </p>
        <p className="text-[10px] font-semibold uppercase tracking-wider text-encre-500">{libelle}</p>
      </div>
    </div>
  );
}

/** Profil de performance (toile d'araignée) : chaque axe va de 0 à 100. */
export function GrapheRadar({ donnees, nom = 'Score' }) {
  return (
    <ResponsiveContainer width="100%" height="100%">
      <RadarChart data={donnees} outerRadius="60%">
        <PolarGrid stroke={COULEURS.encrePale} />
        <PolarAngleAxis dataKey="axe" tick={{ fontSize: 11, fill: COULEURS.texte }} />
        <PolarRadiusAxis angle={90} domain={[0, 100]} tick={false} axisLine={false} />
        <Tooltip content={<InfoBulle format={(v) => `${Math.round(v)} / 100`} />} />
        <Radar dataKey="valeur" name={nom} stroke={COULEURS.vert} fill={COULEURS.vertClair} fillOpacity={0.4} strokeWidth={2} animationDuration={1200} />
      </RadarChart>
    </ResponsiveContainer>
  );
}

/** Entonnoir : chaque étape garde la largeur proportionnelle à la première. */
export function Entonnoir({ etapes }) {
  const base = Math.max(1, etapes[0]?.valeur ?? 1);

  return (
    <ol className="space-y-2.5">
      {etapes.map((etape, i) => {
        const largeur = Math.max(4, (etape.valeur / base) * 100);
        const precedente = i > 0 ? etapes[i - 1].valeur : null;

        return (
          <li key={etape.libelle}>
            <div className="mb-1 flex items-baseline justify-between text-xs">
              <span className="font-semibold text-encre-700">{etape.libelle}</span>
              <span className="text-encre-500">
                <strong className="text-encre-900">{formaterEntier(etape.valeur)}</strong>
                {precedente ? ` · ${Math.round((etape.valeur / Math.max(1, precedente)) * 100)} % de l’étape précédente` : ''}
              </span>
            </div>
            <div className="h-6 overflow-hidden rounded-md bg-encre-100">
              <div
                className="pousse-x h-full rounded-md"
                style={{
                  width: `${largeur}%`,
                  '--d': `${i * 140}ms`,
                  background: etape.couleur ?? SERIE[i % SERIE.length],
                }}
              />
            </div>
          </li>
        );
      })}
    </ol>
  );
}

const NIVEAUX_CHALEUR = ['#f3f8ec', '#c9e1a9', '#a5cf78', '#5f9a33', '#386221'];
const JOURS = ['L', 'M', 'M', 'J', 'V', 'S', 'D'];

/** Carte de chaleur type « contributions » : activité par jour sur plusieurs semaines. */
export function CarteChaleur({ grille, unite = 'commande' }) {
  return (
    <div className="flex gap-2 overflow-x-auto pb-1">
      <div className="flex flex-col justify-between py-0.5 pr-1 text-[10px] font-semibold text-encre-400">
        {JOURS.map((j, i) => (
          <span key={i} className="flex h-5 items-center">{j}</span>
        ))}
      </div>
      {grille.colonnes.map((semaine, s) => (
        <div key={s} className="flex flex-col gap-1">
          {semaine.map((jour) => {
            const niveau =
              jour.valeur === null
                ? null
                : jour.valeur === 0
                  ? 0
                  : Math.min(4, 1 + Math.floor((jour.valeur / Math.max(1, grille.max)) * 3.999));

            return (
              <span
                key={jour.t}
                title={
                  jour.valeur === null
                    ? ''
                    : `${new Date(jour.t).toLocaleDateString('fr-FR')} · ${jour.valeur} ${unite}${jour.valeur > 1 ? 's' : ''}`
                }
                style={{
                  background: niveau === null ? 'transparent' : NIVEAUX_CHALEUR[niveau],
                  '--d': `${s * 45}ms`,
                }}
                className={`pousse-y h-5 w-5 rounded-[5px] ${niveau === 0 ? 'ring-1 ring-inset ring-encre-200/70' : ''}`}
              />
            );
          })}
        </div>
      ))}
    </div>
  );
}

/** Segment de période (7 j · 30 j · 90 j · 12 mois), comme un slicer Power BI. */
export function FiltrePeriode({ valeur, onChange }) {
  return (
    <div role="tablist" aria-label="Période" className="inline-flex gap-1 rounded-lg border border-encre-200 bg-white p-1 shadow-sm">
      {PERIODES.map((periode) => (
        <button
          key={periode.cle}
          type="button"
          role="tab"
          aria-selected={valeur === periode.cle}
          onClick={() => onChange(periode.cle)}
          className={`rounded-md px-3 py-1.5 text-xs font-bold transition ${
            valeur === periode.cle ? 'bg-souk-700 text-white shadow-sm' : 'text-encre-600 hover:bg-souk-50'
          }`}
        >
          {periode.libelle}
        </button>
      ))}
    </div>
  );
}

/** Barre de données dans une cellule de tableau (valeur relative à `max`). */
export function BarreDonnee({ valeur, max, couleur = COULEURS.vertClair, texte }) {
  const largeur = max > 0 ? Math.max(2, (valeur / max) * 100) : 0;

  return (
    <div className="flex min-w-[130px] items-center gap-2">
      <div className="h-2 flex-1 overflow-hidden rounded-full bg-encre-100">
        <div className="pousse-x h-full rounded-full" style={{ width: `${largeur}%`, background: couleur }} />
      </div>
      <span className="w-20 text-right text-xs font-semibold text-encre-800">{texte ?? formaterEntier(valeur)}</span>
    </div>
  );
}
