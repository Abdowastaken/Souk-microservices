import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { AlertTriangle, Banknote, ClipboardList, Receipt, ShoppingBasket, Truck } from 'lucide-react';
import { commandesApi } from '../../api/commandesApi';
import { stockApi } from '../../api/stockApi';
import { useRequete } from '../../hooks/useRequete';
import { LIBELLES_STATUT_COMMANDE, formaterDH, formaterKg, formaterNombre } from '../../i18n/libelles';
import { TEXTES_DASHBOARD } from '../../i18n/textes';
import { MOIS_PAR_DEFAUT, fusionnerSeries, lireSerie, lireTotal, traduireLibelles, variationMensuelle } from '../../lib/statistiques';
import { Button, StatCard } from '../../components/ui';
import { GrapheBarres, GrapheCourbe } from '../../components/graphiques/Graphiques';
import { DernieresCommandes, EnteteDashboard, GrapheStat, GrilleGraphes, GrilleStats } from '../../components/dashboard/Blocs';

const T = TEXTES_DASHBOARD.marchand;
const S = TEXTES_DASHBOARD.series;
const formatKg = (v) => `${formaterKg(v)} kg`;

/** Tableau de bord marchand : GET /stock/statistiques et /commandes/statistiques (ses commandes). */
export function DashboardSection() {
  const navigate = useNavigate();
  const [mois, setMois] = useState(MOIS_PAR_DEFAUT);
  const stock = useRequete(`stats-marchand-stock-${mois}`, () => stockApi.statistiques(mois));
  const commandes = useRequete(`stats-marchand-commandes-${mois}`, () => commandesApi.statistiques(mois));

  const s = stock.donnees;
  const c = commandes.donnees;

  return (
    <div className="space-y-6">
      <EnteteDashboard titre={T.titre} stats={s ?? c} mois={mois} onMois={setMois} />

      <GrilleStats>
        <StatCard
          libelle={T.chiffreAffaires}
          icone={Banknote}
          chargement={stock.chargement}
          valeur={formaterDH(lireTotal(s, 'chiffre_affaires'))}
          variation={variationMensuelle(lireSerie(s, 'chiffre_affaires_par_mois'))}
          libelleVariation={TEXTES_DASHBOARD.vsMoisPrecedent}
        />
        <StatCard libelle={T.ventes} icone={Receipt} ton="ardoise" chargement={stock.chargement} valeur={formaterNombre(lireTotal(s, 'ventes_confirmees'))} />
        <StatCard
          libelle={T.alertes}
          icone={AlertTriangle}
          ton="safran"
          chargement={stock.chargement}
          valeur={formaterNombre(lireTotal(s, 'stocks_en_alerte'))}
          aide={T.alertesAide}
        />
        <StatCard
          libelle={T.achats}
          icone={Truck}
          ton="agrume"
          chargement={commandes.chargement}
          valeur={formaterDH(lireTotal(c, 'montant_total'))}
          variation={variationMensuelle(lireSerie(c, 'montant_par_mois'))}
          libelleVariation={TEXTES_DASHBOARD.vsMoisPrecedent}
        />
        <StatCard libelle={T.commandes} icone={ClipboardList} ton="terre" chargement={commandes.chargement} valeur={formaterNombre(lireTotal(c, 'commandes'))} />
        <StatCard libelle={T.reclamations} icone={AlertTriangle} ton="tomate" chargement={commandes.chargement} valeur={formaterNombre(lireTotal(c, 'reclamations'))} />
      </GrilleStats>

      <div className="flex justify-end">
        <Button variante="accent" icone={ShoppingBasket} onClick={() => navigate('/marchand/offres')}>
          {T.ouvrirCatalogue}
        </Button>
      </div>

      <GrilleGraphes>
        <GrapheStat
          requete={stock}
          series={['chiffre_affaires_par_mois']}
          titre={T.grapheCA}
          rendu={(d) => (
            <GrapheCourbe
              donnees={fusionnerSeries(d, ['chiffre_affaires_par_mois'])}
              series={[{ cle: 'chiffre_affaires_par_mois', nom: S.chiffreAffaires }]}
              format={(v) => formaterDH(v)}
            />
          )}
        />
        <GrapheStat
          requete={stock}
          series={['ventes_confirmees_par_mois']}
          titre={T.grapheVentes}
          rendu={(d) => (
            <GrapheBarres mensuel donnees={fusionnerSeries(d, ['ventes_confirmees_par_mois'])} series={[{ cle: 'ventes_confirmees_par_mois', nom: S.ventes, couleur: 2 }]} />
          )}
        />
        <GrapheStat
          requete={stock}
          series={['top_produits_vendus_kg']}
          titre={T.grapheTop}
          description={T.grapheTopDescription}
          rendu={(d) => (
            <GrapheBarres horizontal format={formatKg} donnees={lireSerie(d, 'top_produits_vendus_kg')} series={[{ cle: 'valeur', nom: S.quantite, couleur: 1 }]} />
          )}
        />
        <GrapheStat
          requete={stock}
          series={['stocks_en_alerte']}
          titre={T.grapheAlertes}
          description={T.grapheAlertesDescription}
          rendu={(d) => (
            <GrapheBarres horizontal format={formatKg} donnees={lireSerie(d, 'stocks_en_alerte')} series={[{ cle: 'valeur', nom: S.quantite, couleur: 3 }]} />
          )}
        />
        <GrapheStat
          requete={commandes}
          series={['montant_par_mois']}
          titre={T.grapheAchats}
          rendu={(d) => (
            <GrapheBarres mensuel format={(v) => formaterDH(v)} donnees={fusionnerSeries(d, ['montant_par_mois'])} series={[{ cle: 'montant_par_mois', nom: S.montant, couleur: 5 }]} />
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
              series={[{ cle: 'valeur', nom: S.commandes }]}
            />
          )}
        />
      </GrilleGraphes>

      <DernieresCommandes />
    </div>
  );
}
