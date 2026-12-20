import { useState } from 'react';
import { AlertOctagon, Banknote, ClipboardList, Store, Wallet, WalletCards } from 'lucide-react';
import { catalogueApi } from '../../api/catalogueApi';
import { commandesApi } from '../../api/commandesApi';
import { marcheApi } from '../../api/marcheApi';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_STATUT_BOUTIQUE,
  LIBELLES_STATUT_COMMANDE,
  LIBELLES_STATUT_RECLAMATION,
  formaterDH,
  formaterNombre,
  formaterPrixKg,
} from '../../i18n/libelles';
import { TEXTES_DASHBOARD } from '../../i18n/textes';
import { MOIS_PAR_DEFAUT, fusionnerSeries, lireSerie, lireTotal, traduireLibelles, variationMensuelle } from '../../lib/statistiques';
import { StatCard } from '../../components/ui';
import { GrapheBarres, GrapheCourbe, GrapheDonut } from '../../components/graphiques/Graphiques';
import { DernieresCommandes, EnteteDashboard, GrapheStat, GrilleGraphes, GrilleStats } from '../../components/dashboard/Blocs';

const T = TEXTES_DASHBOARD.responsable;
const S = TEXTES_DASHBOARD.series;

/**
 * Tableau de bord du responsable : GET /marche/marches/{id}/statistiques (son
 * marché), /commandes/statistiques (limité à son marché par le serveur) et
 * /catalogue/statistiques.
 */
export function DashboardSection({ marcheId }) {
  const [mois, setMois] = useState(MOIS_PAR_DEFAUT);
  const marche = useRequete(`stats-resp-marche-${marcheId}-${mois}`, () => marcheApi.statistiques(marcheId, mois));
  const commandes = useRequete(`stats-resp-commandes-${mois}`, () => commandesApi.statistiques(mois));
  const catalogue = useRequete(`stats-resp-catalogue-${mois}`, () => catalogueApi.statistiques(mois));

  const m = marche.donnees;
  const c = commandes.donnees;

  return (
    <div className="space-y-6">
      <EnteteDashboard titre={T.titre} stats={m ?? c} mois={mois} onMois={setMois} />

      <GrilleStats>
        <StatCard
          libelle={T.boutiques}
          icone={Store}
          chargement={marche.chargement}
          valeur={formaterNombre(lireTotal(m, 'boutiques_occupees'))}
          aide={T.boutiquesAide(lireTotal(m, 'boutiques_libres'))}
        />
        <StatCard
          libelle={T.loyersPayes}
          icone={Wallet}
          ton="souk"
          chargement={marche.chargement}
          valeur={formaterDH(lireTotal(m, 'montant_loyers_payes'))}
          aide={T.loyersPayesAide(lireTotal(m, 'loyers_payes'))}
        />
        <StatCard
          libelle={T.loyersImpayes}
          icone={WalletCards}
          ton="tomate"
          chargement={marche.chargement}
          valeur={formaterDH(lireTotal(m, 'montant_loyers_impayes'))}
          aide={T.loyersImpayesAide(lireTotal(m, 'loyers_impayes'))}
        />
        <StatCard libelle={T.commandes} icone={ClipboardList} ton="agrume" chargement={commandes.chargement} valeur={formaterNombre(lireTotal(c, 'commandes'))} />
        <StatCard
          libelle={T.montant}
          icone={Banknote}
          ton="ardoise"
          chargement={commandes.chargement}
          valeur={formaterDH(lireTotal(c, 'montant_total'))}
          variation={variationMensuelle(lireSerie(c, 'montant_par_mois'))}
          libelleVariation={TEXTES_DASHBOARD.vsMoisPrecedent}
        />
        <StatCard libelle={T.strikes} icone={AlertOctagon} ton="safran" chargement={commandes.chargement} valeur={formaterNombre(lireTotal(c, 'strikes_actifs'))} />
      </GrilleStats>

      <GrilleGraphes>
        <GrapheStat
          requete={marche}
          series={['montant_loyers_payes', 'montant_loyers_impayes']}
          titre={T.grapheLoyers}
          description={T.grapheLoyersDescription}
          rendu={(d) => (
            <GrapheBarres
              mensuel
              empile
              format={(v) => formaterDH(v)}
              donnees={fusionnerSeries(d, ['montant_loyers_payes', 'montant_loyers_impayes'])}
              series={[
                { cle: 'montant_loyers_payes', nom: S.loyersPayes },
                { cle: 'montant_loyers_impayes', nom: S.loyersImpayes, couleur: 4 },
              ]}
            />
          )}
        />
        <GrapheStat
          requete={marche}
          series={['boutiques_par_statut']}
          titre={T.grapheBoutiques}
          rendu={(d) => <GrapheDonut nom={S.boutiques} donnees={traduireLibelles(lireSerie(d, 'boutiques_par_statut'), LIBELLES_STATUT_BOUTIQUE)} />}
        />
        <GrapheStat
          requete={commandes}
          series={['montant_par_mois']}
          titre={T.grapheMontant}
          rendu={(d) => (
            <GrapheCourbe donnees={fusionnerSeries(d, ['montant_par_mois'])} series={[{ cle: 'montant_par_mois', nom: S.montant }]} format={(v) => formaterDH(v)} />
          )}
        />
        <GrapheStat
          requete={commandes}
          series={['commandes_par_statut']}
          titre={T.grapheStatuts}
          rendu={(d) => (
            <GrapheBarres
              horizontal
              largeurEtiquette={130}
              donnees={traduireLibelles(lireSerie(d, 'commandes_par_statut'), LIBELLES_STATUT_COMMANDE)}
              series={[{ cle: 'valeur', nom: S.commandes, couleur: 1 }]}
            />
          )}
        />
        <GrapheStat
          requete={commandes}
          series={['reclamations_par_statut']}
          titre={T.grapheReclamations}
          rendu={(d) => (
            <GrapheBarres
              donnees={traduireLibelles(lireSerie(d, 'reclamations_par_statut'), LIBELLES_STATUT_RECLAMATION)}
              series={[{ cle: 'valeur', nom: S.reclamations, couleur: 2 }]}
            />
          )}
        />
        <GrapheStat
          requete={commandes}
          series={['strikes_actifs_par_fournisseur']}
          titre={T.grapheStrikes}
          rendu={(d) => (
            <GrapheBarres horizontal donnees={lireSerie(d, 'strikes_actifs_par_fournisseur')} series={[{ cle: 'valeur', nom: S.strikes, couleur: 4 }]} />
          )}
        />
      </GrilleGraphes>

      <GrapheStat
        requete={catalogue}
        series={['prix_moyen_par_produit']}
        titre={T.graphePrix}
        description={T.graphePrixDescription}
        rendu={(d) => (
          <GrapheBarres donnees={lireSerie(d, 'prix_moyen_par_produit')} format={formaterPrixKg} series={[{ cle: 'valeur', nom: S.prixMoyen, couleur: 5 }]} />
        )}
      />

      <DernieresCommandes />
    </div>
  );
}
