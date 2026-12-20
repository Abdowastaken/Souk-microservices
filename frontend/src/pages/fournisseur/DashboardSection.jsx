import { useState } from 'react';
import { AlertOctagon, AlertTriangle, Banknote, ClipboardList, Tags } from 'lucide-react';
import { catalogueApi } from '../../api/catalogueApi';
import { commandesApi } from '../../api/commandesApi';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_CATEGORIE,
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

const T = TEXTES_DASHBOARD.fournisseur;
const S = TEXTES_DASHBOARD.series;

/** Tableau de bord fournisseur : GET /commandes/statistiques et /catalogue/statistiques (ses offres). */
export function DashboardSection() {
  const [mois, setMois] = useState(MOIS_PAR_DEFAUT);
  const commandes = useRequete(`stats-fournisseur-commandes-${mois}`, () => commandesApi.statistiques(mois));
  const catalogue = useRequete(`stats-fournisseur-catalogue-${mois}`, () => catalogueApi.statistiques(mois));

  const c = commandes.donnees;
  const o = catalogue.donnees;

  return (
    <div className="space-y-6">
      <EnteteDashboard titre={T.titre} stats={c ?? o} mois={mois} onMois={setMois} />

      <GrilleStats>
        <StatCard
          libelle={T.chiffreAffaires}
          icone={Banknote}
          chargement={commandes.chargement}
          valeur={formaterDH(lireTotal(c, 'montant_total'))}
          variation={variationMensuelle(lireSerie(c, 'montant_par_mois'))}
          libelleVariation={TEXTES_DASHBOARD.vsMoisPrecedent}
        />
        <StatCard libelle={T.commandes} icone={ClipboardList} ton="agrume" chargement={commandes.chargement} valeur={formaterNombre(lireTotal(c, 'commandes'))} />
        <StatCard
          libelle={T.offres}
          icone={Tags}
          ton="ardoise"
          chargement={catalogue.chargement}
          valeur={formaterNombre(lireTotal(o, 'offres_actives'))}
          aide={T.offresAide(lireTotal(o, 'produits_proposes'))}
        />
        <StatCard libelle={T.reclamations} icone={AlertTriangle} ton="safran" chargement={commandes.chargement} valeur={formaterNombre(lireTotal(c, 'reclamations'))} />
        <StatCard libelle={T.strikes} icone={AlertOctagon} ton="tomate" chargement={commandes.chargement} valeur={formaterNombre(lireTotal(c, 'strikes_actifs'))} />
      </GrilleStats>

      <GrilleGraphes>
        <GrapheStat
          requete={commandes}
          series={['montant_par_mois']}
          titre={T.grapheCA}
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
          requete={catalogue}
          series={['offres_actives_par_categorie']}
          titre={T.grapheCategories}
          rendu={(d) => <GrapheDonut nom={S.offres} donnees={traduireLibelles(lireSerie(d, 'offres_actives_par_categorie'), LIBELLES_CATEGORIE)} />}
        />
        <GrapheStat
          requete={catalogue}
          series={['prix_moyen_par_produit']}
          titre={T.graphePrix}
          description={T.graphePrixDescription}
          rendu={(d) => (
            <GrapheBarres horizontal format={formaterPrixKg} donnees={lireSerie(d, 'prix_moyen_par_produit')} series={[{ cle: 'valeur', nom: S.prixMoyen, couleur: 2 }]} />
          )}
        />
        <GrapheStat
          requete={catalogue}
          series={['offres_publiees_par_mois']}
          titre={T.graphePublications}
          rendu={(d) => (
            <GrapheBarres mensuel donnees={fusionnerSeries(d, ['offres_publiees_par_mois'])} series={[{ cle: 'offres_publiees_par_mois', nom: S.offres, couleur: 5 }]} />
          )}
        />
        <GrapheStat
          requete={commandes}
          series={['reclamations_par_statut']}
          titre={T.grapheReclamations}
          rendu={(d) => (
            <GrapheBarres
              donnees={traduireLibelles(lireSerie(d, 'reclamations_par_statut'), LIBELLES_STATUT_RECLAMATION)}
              series={[{ cle: 'valeur', nom: S.reclamations, couleur: 4 }]}
            />
          )}
        />
      </GrilleGraphes>

      <DernieresCommandes />
    </div>
  );
}
