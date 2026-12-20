import { CalendarRange } from 'lucide-react';
import { commandesApi } from '../../api/commandesApi';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_STATUT_COMMANDE,
  LIBELLES_STATUT_PAIEMENT,
  formaterDH,
  formaterDate,
} from '../../i18n/libelles';
import { TEXTES_DASHBOARD } from '../../i18n/textes';
import { CHOIX_MOIS, lireSerie, sontSeriesVides } from '../../lib/statistiques';
import { BadgeStatut, Card, ChartCard, Skeleton, Table } from '../ui';

const T = TEXTES_DASHBOARD;

/** Choix du paramètre ?mois=N des endpoints de statistiques. */
export function SelecteurPeriode({ mois, onChange }) {
  return (
    <div role="group" aria-label={T.periode} className="inline-flex rounded-xl border border-encre-200 bg-white p-1 shadow-sm">
      {CHOIX_MOIS.map((n) => (
        <button
          key={n}
          type="button"
          onClick={() => onChange(n)}
          aria-pressed={mois === n}
          className={`rounded-lg px-3 py-1.5 text-sm font-semibold transition ${
            mois === n ? 'bg-souk-600 text-white' : 'text-encre-600 hover:bg-souk-50 hover:text-souk-800'
          }`}
        >
          {T.mois(n)}
        </button>
      ))}
    </div>
  );
}

/** Titre du tableau de bord, période réelle renvoyée par l'API et sélecteur. */
export function EnteteDashboard({ titre, stats, mois, onMois }) {
  const periode = stats?.periode;

  return (
    <div className="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 className="font-display text-2xl font-semibold">{titre}</h2>
        <div className="mt-1 flex items-center gap-1.5 text-sm text-encre-600">
          <CalendarRange aria-hidden="true" className="h-4 w-4" />
          {periode ? T.du(formaterDate(periode.debut), formaterDate(periode.fin)) : <Skeleton className="h-4 w-48" />}
        </div>
      </div>
      <SelecteurPeriode mois={mois} onChange={onMois} />
    </div>
  );
}

export function GrilleStats({ children }) {
  return <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">{children}</div>;
}

export function GrilleGraphes({ children }) {
  return <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">{children}</div>;
}

/**
 * Graphique lié à une requête de statistiques : chargement, erreur (Réessayer)
 * et état vide sont déduits de la requête et des séries citées dans `series`.
 */
export function GrapheStat({ requete, series, rendu, ...props }) {
  const { donnees, chargement, erreur, recharger } = requete;
  const pret = !chargement && !erreur && Boolean(donnees);
  const vide = pret && sontSeriesVides(...series.map((nom) => lireSerie(donnees, nom)));

  return (
    <ChartCard chargement={chargement} erreur={erreur} vide={vide} onReessayer={recharger} {...props}>
      {pret && !vide ? rendu(donnees) : null}
    </ChartCard>
  );
}

/** Dernières commandes réelles (GET /commandes, filtré par le serveur selon le rôle). */
export function DernieresCommandes({ limite = 6 }) {
  const { donnees, chargement, erreur, recharger } = useRequete('dashboard-dernieres-commandes', () =>
    commandesApi.listerCommandes(),
  );

  if (chargement || erreur) {
    return (
      <ChartCard
        titre={T.dernieresCommandes}
        chargement={chargement}
        erreur={erreur}
        onReessayer={recharger}
        hauteur={200}
      />
    );
  }

  const lignes = [...(donnees ?? [])]
    .sort((a, b) => new Date(b.created_at) - new Date(a.created_at))
    .slice(0, limite);

  return (
    <Card titre={T.dernieresCommandes} description={T.dernieresCommandesDescription}>
      <Table
        legende={T.dernieresCommandes}
        vide={T.aucuneCommande}
        lignes={lignes}
        colonnes={[
          { cle: 'id', libelle: T.colonnes.numero, rendu: (c) => <span className="font-semibold text-encre-900">#{c.id}</span> },
          { cle: 'date', libelle: T.colonnes.date, rendu: (c) => formaterDate(c.created_at) },
          { cle: 'statut', libelle: T.colonnes.statut, rendu: (c) => <BadgeStatut statut={c.statut} libelles={LIBELLES_STATUT_COMMANDE} /> },
          { cle: 'paiement', libelle: T.colonnes.paiement, rendu: (c) => <BadgeStatut statut={c.statut_paiement} libelles={LIBELLES_STATUT_PAIEMENT} /> },
          { cle: 'montant', libelle: T.colonnes.montant, alignement: 'droite', rendu: (c) => formaterDH(c.montant_total, 2) },
        ]}
      />
    </Card>
  );
}
