import { Badge, Carte, EtatVide } from '../ui';
import {
  LIBELLES_STATUT_COMMANDE,
  LIBELLES_STATUT_PAIEMENT,
  formaterDate,
  formaterMontant,
} from '../../i18n/libelles';
import { estValorisee, libelleMarche, montantCommande, num } from '../../lib/analytique';
import { classesTableau, classesTd, classesTh } from '../../styles/ui';
import { COULEURS } from './palette';
import { BarreDonnee } from './Graphiques';

export function tonStatutCommande(statut) {
  if (['receptionnee', 'livree'].includes(statut)) {
    return 'succes';
  }
  if (['refusee', 'annulee', 'litige'].includes(statut)) {
    return 'danger';
  }
  if (statut === 'en_attente') {
    return 'alerte';
  }

  return 'info';
}

/** Grille responsive standard d'indicateurs. */
export function GrilleKpi({ children, trois = false }) {
  return (
    <div className={`grid grid-cols-1 gap-4 sm:grid-cols-2 ${trois ? 'xl:grid-cols-3' : 'xl:grid-cols-4'}`}>
      {children}
    </div>
  );
}

/** Dernières commandes de la période, filtrables par le statut choisi dans le donut. */
export function DernieresCommandes({ commandes, statutSelectionne, onEffacer, colonnes = [], limite = 8, titre = 'Dernières commandes' }) {
  const filtrees = statutSelectionne ? commandes.filter((c) => c.statut === statutSelectionne) : commandes;
  const lignes = filtrees.slice(0, limite);
  const maxMontant = Math.max(1, ...lignes.map(montantCommande));

  return (
    <Carte
      titre={titre}
      description={
        statutSelectionne
          ? `Filtré sur le statut « ${LIBELLES_STATUT_COMMANDE[statutSelectionne]} » (sélection du graphique).`
          : 'Cliquez sur une part du graphique des statuts pour filtrer cette liste.'
      }
      actions={
        statutSelectionne ? (
          <button type="button" onClick={onEffacer} className="rounded-lg border border-encre-300 bg-white px-3 py-1.5 text-xs font-semibold text-encre-700 hover:bg-encre-50">
            Effacer le filtre
          </button>
        ) : null
      }
    >
      {lignes.length === 0 ? (
        <EtatVide>Aucune commande sur cette période.</EtatVide>
      ) : (
        <div className="overflow-x-auto">
          <table className={classesTableau}>
            <thead>
              <tr>
                <th className={classesTh}>N°</th>
                <th className={classesTh}>Date</th>
                {colonnes.includes('marche') ? <th className={classesTh}>Marché</th> : null}
                {colonnes.includes('fournisseur') ? <th className={classesTh}>Fournisseur</th> : null}
                <th className={classesTh}>Statut</th>
                <th className={classesTh}>Paiement</th>
                <th className={classesTh}>Montant (DH)</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-encre-100">
              {lignes.map((c) => (
                <tr key={c.id} className="transition hover:bg-souk-50/60">
                  <td className={classesTd}><span className="font-semibold text-encre-900">#{c.id}</span></td>
                  <td className={classesTd}>{formaterDate(c.created_at)}</td>
                  {colonnes.includes('marche') ? <td className={classesTd}>{libelleMarche(c.marche_id)}</td> : null}
                  {colonnes.includes('fournisseur') ? <td className={classesTd}>#{c.fournisseur_id}</td> : null}
                  <td className={classesTd}><Badge ton={tonStatutCommande(c.statut)}>{LIBELLES_STATUT_COMMANDE[c.statut]}</Badge></td>
                  <td className={classesTd}>
                    {estValorisee(c) ? (
                      <Badge ton={c.statut_paiement === 'paye' ? 'succes' : c.statut_paiement === 'partiel' ? 'alerte' : 'neutre'}>
                        {LIBELLES_STATUT_PAIEMENT[c.statut_paiement]}
                      </Badge>
                    ) : '—'}
                  </td>
                  <td className={classesTd}>
                    <BarreDonnee
                      valeur={num(c.montant_total)}
                      max={maxMontant}
                      couleur={c.statut === 'refusee' || c.statut === 'annulee' ? COULEURS.encrePale : COULEURS.vertClair}
                      texte={formaterMontant(c.montant_total)}
                    />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Carte>
  );
}

/** Barre de progression étiquetée avec repères d'alerte (strikes, remplissage…). */
export function BarreSeuil({ libelle, valeur, alerte, max, detail }) {
  const ratio = Math.min(1, max ? valeur / max : 0);
  const couleur = valeur >= max ? COULEURS.tomate : valeur >= alerte ? COULEURS.orangeClair : COULEURS.vertClair;

  return (
    <div>
      <div className="mb-1 flex items-baseline justify-between text-sm">
        <span className="font-semibold text-encre-800">{libelle}</span>
        <span className="text-xs text-encre-500">{detail ?? `${valeur} / ${max}`}</span>
      </div>
      <div className="relative h-3 overflow-hidden rounded-full bg-encre-100">
        <div className="pousse-x h-full rounded-full" style={{ width: `${Math.max(ratio * 100, valeur > 0 ? 4 : 0)}%`, background: couleur }} />
        <span className="absolute inset-y-0 w-px bg-encre-400/70" style={{ left: `${(alerte / max) * 100}%` }} title={`Alerte à ${alerte}`} />
      </div>
    </div>
  );
}
