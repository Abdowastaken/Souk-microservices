import { Alerte, Chargement } from '../ui';
import { FiltrePeriode } from './Graphiques';

/**
 * Entête commun des tableaux de bord : période, bascule « données d'exemple »,
 * état de chargement et d'erreur. Le contenu n'est affiché que quand les données
 * sont prêtes (réelles ou d'exemple).
 */
export function EnveloppeDashboard({
  periode,
  onPeriode,
  demo,
  onDemo,
  vide,
  chargement,
  erreurs = [],
  titre,
  children,
}) {
  const erreur = erreurs.find(Boolean);

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-encre-200/80 bg-white/80 p-3 shadow-sm backdrop-blur">
        <div className="flex items-center gap-3">
          <span className="relative flex h-2.5 w-2.5">
            <span className="pulse-douce absolute inline-flex h-full w-full rounded-full bg-souk-400" />
            <span className="relative inline-flex h-2.5 w-2.5 rounded-full bg-souk-600" />
          </span>
          <p className="text-sm font-semibold text-souk-900">{titre}</p>
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <FiltrePeriode valeur={periode} onChange={onPeriode} />
          <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-encre-600">
            <input
              type="checkbox"
              checked={demo}
              onChange={(e) => onDemo(e.target.checked)}
              className="h-4 w-4 rounded border-encre-300 text-souk-700 focus:ring-souk-400"
            />
            Données d’exemple
          </label>
        </div>
      </div>

      {!demo && vide && !chargement ? (
        <Alerte ton="info">
          Aucune activité enregistrée pour le moment : les graphiques se rempliront avec vos commandes, ventes et
          offres. Cochez « Données d’exemple » pour voir à quoi ressemble le tableau de bord rempli.
        </Alerte>
      ) : null}
      {demo ? (
        <Alerte ton="alerte">
          Aperçu avec des données fictives générées par le frontend : rien n’est enregistré ni envoyé au serveur.
        </Alerte>
      ) : null}
      {!demo && erreur ? <Alerte>{erreur}</Alerte> : null}

      {chargement && !demo ? <Chargement message="Calcul des indicateurs…" /> : children}
    </div>
  );
}
