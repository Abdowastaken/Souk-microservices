import { useState } from 'react';
import { Banknote, ClipboardList, Hourglass, Tags, UserPlus, Users } from 'lucide-react';
import { authApi } from '../../api/authApi';
import { catalogueApi } from '../../api/catalogueApi';
import { commandesApi } from '../../api/commandesApi';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_CATEGORIE,
  LIBELLES_ROLE,
  LIBELLES_STATUT_COMMANDE,
  LIBELLES_STATUT_RECLAMATION,
  formaterDH,
  formaterNombre,
} from '../../i18n/libelles';
import { TEXTES_DASHBOARD } from '../../i18n/textes';
import { MOIS_PAR_DEFAUT, fusionnerSeries, lireSerie, lireTotal, traduireLibelles, variationMensuelle } from '../../lib/statistiques';
import { StatCard } from '../../components/ui';
import { GrapheBarres, GrapheCourbe, GrapheDonut } from '../../components/graphiques/Graphiques';
import { DernieresCommandes, EnteteDashboard, GrapheStat, GrilleGraphes, GrilleStats } from '../../components/dashboard/Blocs';

const T = TEXTES_DASHBOARD.admin;
const S = TEXTES_DASHBOARD.series;

/** Tableau de bord admin : GET /auth/admin/statistiques, /commandes/statistiques, /catalogue/statistiques. */
export function DashboardSection() {
  const [mois, setMois] = useState(MOIS_PAR_DEFAUT);
  const auth = useRequete(`stats-admin-auth-${mois}`, () => authApi.statistiques(mois));
  const commandes = useRequete(`stats-admin-commandes-${mois}`, () => commandesApi.statistiques(mois));
  const catalogue = useRequete(`stats-admin-catalogue-${mois}`, () => catalogueApi.statistiques(mois));

  const a = auth.donnees;
  const c = commandes.donnees;

  return (
    <div className="space-y-6">
      <EnteteDashboard titre={T.titre} stats={a ?? c} mois={mois} onMois={setMois} />

      <GrilleStats>
        <StatCard libelle={T.utilisateurs} icone={Users} chargement={auth.chargement} valeur={formaterNombre(lireTotal(a, 'utilisateurs'))} />
        <StatCard
          libelle={T.inscriptions}
          icone={UserPlus}
          ton="ardoise"
          chargement={auth.chargement}
          valeur={formaterNombre(lireTotal(a, 'inscriptions'))}
          variation={variationMensuelle(lireSerie(a, 'inscriptions_par_mois'))}
          libelleVariation={TEXTES_DASHBOARD.vsMoisPrecedent}
        />
        <StatCard
          libelle={T.validations}
          icone={Hourglass}
          ton="safran"
          chargement={auth.chargement}
          valeur={formaterNombre(lireTotal(a, 'fournisseurs_en_attente') + lireTotal(a, 'livreurs_en_attente'))}
          aide={T.validationsAide(lireTotal(a, 'fournisseurs_en_attente'), lireTotal(a, 'livreurs_en_attente'))}
        />
        <StatCard
          libelle={T.commandes}
          icone={ClipboardList}
          ton="agrume"
          chargement={commandes.chargement}
          valeur={formaterNombre(lireTotal(c, 'commandes'))}
        />
        <StatCard
          libelle={T.montant}
          icone={Banknote}
          chargement={commandes.chargement}
          valeur={formaterDH(lireTotal(c, 'montant_total'))}
          variation={variationMensuelle(lireSerie(c, 'montant_par_mois'))}
          libelleVariation={TEXTES_DASHBOARD.vsMoisPrecedent}
        />
        <StatCard
          libelle={T.offres}
          icone={Tags}
          ton="terre"
          chargement={catalogue.chargement}
          valeur={formaterNombre(lireTotal(catalogue.donnees, 'offres_actives'))}
        />
      </GrilleStats>

      <GrilleGraphes>
        <GrapheStat
          requete={auth}
          series={['inscriptions_par_mois']}
          titre={T.grapheInscriptions}
          rendu={(d) => (
            <GrapheBarres mensuel donnees={fusionnerSeries(d, ['inscriptions_par_mois'])} series={[{ cle: 'inscriptions_par_mois', nom: S.inscriptions }]} />
          )}
        />
        <GrapheStat
          requete={auth}
          series={['utilisateurs_par_role']}
          titre={T.grapheRoles}
          rendu={(d) => <GrapheDonut nom={S.utilisateurs} donnees={traduireLibelles(lireSerie(d, 'utilisateurs_par_role'), LIBELLES_ROLE)} />}
        />
        <GrapheStat
          requete={commandes}
          series={['montant_par_mois']}
          titre={T.grapheMontant}
          description={T.grapheMontantDescription}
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
          requete={auth}
          series={['clients_par_tranche_age']}
          titre={T.grapheAges}
          description={T.grapheAgesDescription}
          rendu={(d) => <GrapheBarres donnees={lireSerie(d, 'clients_par_tranche_age')} series={[{ cle: 'valeur', nom: S.clients, couleur: 2 }]} />}
        />
        <GrapheStat
          requete={auth}
          series={['clients_par_ville']}
          titre={T.grapheVilles}
          rendu={(d) => <GrapheBarres horizontal donnees={lireSerie(d, 'clients_par_ville')} series={[{ cle: 'valeur', nom: S.clients, couleur: 3 }]} />}
        />
        <GrapheStat
          requete={catalogue}
          series={['offres_actives_par_categorie']}
          titre={T.grapheCategories}
          rendu={(d) => <GrapheDonut nom={S.offres} donnees={traduireLibelles(lireSerie(d, 'offres_actives_par_categorie'), LIBELLES_CATEGORIE)} />}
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

      <GrapheStat
        requete={commandes}
        series={['strikes_actifs_par_fournisseur']}
        titre={T.grapheStrikes}
        hauteur={240}
        rendu={(d) => (
          <GrapheBarres horizontal donnees={lireSerie(d, 'strikes_actifs_par_fournisseur')} series={[{ cle: 'valeur', nom: S.strikes, couleur: 4 }]} />
        )}
      />

      <DernieresCommandes />
    </div>
  );
}
