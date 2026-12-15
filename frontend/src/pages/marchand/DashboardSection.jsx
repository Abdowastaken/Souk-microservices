import { useMemo, useState } from 'react';
import { catalogueApi } from '../../api/catalogueApi';
import { commandesApi } from '../../api/commandesApi';
import { marcheApi } from '../../api/marcheApi';
import { stockApi } from '../../api/stockApi';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_QUALITE,
  LIBELLES_STATUT_COMMANDE,
  LIBELLES_STATUT_LOYER,
  formaterMontant,
} from '../../i18n/libelles';
import {
  PERIODES,
  compterPar,
  estValorisee,
  formaterCompact,
  formaterDH,
  montantCommande,
  num,
  parPeriode,
  resteAPayer,
  serieTemporelle,
  sommer,
  sommerPar,
  variation,
} from '../../lib/analytique';
import { trierOffres } from '../../lib/qualite';
import { demoMarchand } from '../../lib/donneesDemo';
import { Carte, EtatVide } from '../../components/ui';
import { Reveal } from '../../components/Reveal';
import { VignetteOffre } from '../../components/PhotosOffre';
import { EnveloppeDashboard } from '../../components/dashboard/EnveloppeDashboard';
import { CarteGraphique, GrapheBarres, GrapheDonut, GrapheSurface, Kpi } from '../../components/dashboard/Graphiques';
import { DernieresCommandes, GrilleKpi } from '../../components/dashboard/PartiesCommunes';
import { COULEUR_STATUT_COMMANDE, COULEURS } from '../../components/dashboard/palette';
import { Etoiles } from './CarteOffre';
import { classesBoutonSecondaire } from '../../styles/ui';

const demoFixe = demoMarchand();
const JOURS_SEMAINE = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
const COULEUR_LOYER = { paye: COULEURS.vertClair, a_payer: COULEURS.ambre, en_retard: COULEURS.tomate };

export function DashboardSection({ onOuvrirCatalogue }) {
  const [periode, setPeriode] = useState('30j');
  const [demo, setDemo] = useState(false);
  const [statutChoisi, setStatutChoisi] = useState(null);

  const commandes = useRequete('dash-m-commandes', () => commandesApi.listerCommandes());
  const stocks = useRequete('dash-m-stocks', () => stockApi.listerStocks());
  const ventes = useRequete('dash-m-ventes', () => stockApi.listerVentes());
  const loyers = useRequete('dash-m-loyers', () => marcheApi.mesLoyers());
  const offres = useRequete('dash-m-offres', () => catalogueApi.listerOffres());

  const donnees = useMemo(
    () =>
      demo
        ? demoFixe
        : {
            commandes: commandes.donnees ?? [],
            stocks: stocks.donnees?.stocks ?? [],
            ventes: ventes.donnees ?? [],
            loyers: loyers.donnees ?? [],
            offres: offres.donnees ?? [],
          },
    [demo, commandes.donnees, stocks.donnees, ventes.donnees, loyers.donnees, offres.donnees],
  );

  const jours = PERIODES.find((p) => p.cle === periode).jours;

  const m = useMemo(() => {
    const confirmees = donnees.ventes.filter((v) => v.statut === 'confirmee');
    const dateVente = (v) => v.confirmee_le ?? v.created_at;
    const ventesP = parPeriode(confirmees, dateVente, jours);
    const achatsP = parPeriode(donnees.commandes, (c) => c.created_at, jours);
    const achats = achatsP.actuel.filter(estValorisee);

    const ca = sommer(ventesP.actuel, (v) => v.total);
    const caPrec = sommer(ventesP.precedent, (v) => v.total);
    const depenses = sommer(achats, montantCommande);

    const serie = serieTemporelle(
      [
        ...confirmees.map((v) => ({ d: dateVente(v), ventes: num(v.total), achats: 0 })),
        ...donnees.commandes.filter(estValorisee).map((c) => ({ d: c.created_at, ventes: 0, achats: montantCommande(c) })),
      ],
      (x) => x.d,
      jours,
      (lot) => ({ ventes: Math.round(sommer(lot, (x) => x.ventes)), achats: Math.round(sommer(lot, (x) => x.achats)) }),
    );

    const produitsVendus = sommerPar(
      ventesP.actuel.flatMap((v) => v.lignes ?? []),
      (l) => l.stock?.produit_nom ?? `Stock #${l.stock_id}`,
      (l) => l.montant_ligne ?? num(l.quantite_kg) * num(l.prix_kg),
      7,
    ).map((p) => ({ libelle: p.cle, ca: Math.round(p.valeur) }));

    const parJour = JOURS_SEMAINE.map((libelle, i) => ({
      libelle,
      ventes: Math.round(
        sommer(ventesP.actuel.filter((v) => (new Date(dateVente(v)).getDay() + 6) % 7 === i), (v) => v.total),
      ),
    }));

    const stockVsSeuil = donnees.stocks.slice(0, 8).map((s) => ({
      libelle: s.produit_nom,
      stock: Math.round(num(s.quantite_kg)),
      seuil: Math.round(num(s.seuil_alerte_kg)),
      sous: s.sous_seuil,
    }));
    const valeurStock = sommer(donnees.stocks, (s) => num(s.quantite_kg) * num(s.prix_vente_kg));
    const alertes = donnees.stocks.filter((s) => s.sous_seuil).length;

    const statuts = compterPar(achatsP.actuel, (c) => c.statut).map((s) => ({
      cle: s.cle, nom: LIBELLES_STATUT_COMMANDE[s.cle] ?? s.cle, valeur: s.valeur, couleur: COULEUR_STATUT_COMMANDE[s.cle],
    }));

    const parFournisseur = sommerPar(achats, (c) => `Fournisseur #${c.fournisseur_id}`, montantCommande, 6)
      .map((p) => ({ libelle: p.cle, depense: Math.round(p.valeur) }));

    const loyersStatuts = compterPar(donnees.loyers, (l) => l.statut).map((l) => ({
      cle: l.cle, nom: LIBELLES_STATUT_LOYER[l.cle] ?? l.cle, valeur: l.valeur, couleur: COULEUR_LOYER[l.cle],
    }));
    const loyerDu = sommer(donnees.loyers.filter((l) => l.statut !== 'paye'), (l) => l.montant);

    return {
      ca, caPrec, depenses, achatsActuels: achatsP.actuel, serie, produitsVendus, parJour, stockVsSeuil,
      valeurStock, alertes, statuts, parFournisseur, loyersStatuts, loyerDu,
      reste: sommer(donnees.commandes, resteAPayer),
      nbVentes: ventesP.actuel.length,
      meilleures: trierOffres(donnees.offres, 'qualite').slice(0, 4),
    };
  }, [donnees, jours]);

  const chargement = commandes.chargement || stocks.chargement;
  const vide = donnees.commandes.length === 0 && donnees.ventes.length === 0 && donnees.stocks.length === 0;

  return (
    <EnveloppeDashboard
      titre="Pilotage de ma boutique"
      periode={periode}
      onPeriode={setPeriode}
      demo={demo}
      onDemo={setDemo}
      vide={vide}
      chargement={chargement}
      erreurs={[commandes.erreur, stocks.erreur, ventes.erreur]}
    >
      <GrilleKpi trois>
        <Kpi libelle="Ventes au détail" icone="argent" valeur={m.ca} format={formaterDH} delta={variation(m.ca, m.caPrec)} aide={`${m.nbVentes} ventes confirmées`} serie={m.serie} cleSerie="ventes" couleur={COULEURS.vert} />
        <Kpi libelle="Achats fournisseurs" icone="panier" valeur={m.depenses} format={formaterDH} aide="commandes acceptées" serie={m.serie} cleSerie="achats" couleur={COULEURS.orange} delai={60} />
        <Kpi libelle="Valeur du stock" icone="colis" valeur={m.valeurStock} format={formaterDH} aide="au prix de vente" couleur={COULEURS.vertClair} delai={120} />
        <Kpi libelle="Alertes de stock" icone="alerte" valeur={m.alertes} aide={m.alertes ? 'produits sous le seuil' : 'stock suffisant'} deltaInverse couleur={m.alertes ? COULEURS.tomate : COULEURS.vertClair} delai={180} />
        <Kpi libelle="Reste à payer (fournisseurs)" icone="horloge" valeur={m.reste} format={formaterDH} aide="commandes acceptées non soldées" couleur={COULEURS.ambre} />
        <Kpi libelle="Loyer à régler" icone="boutique" valeur={m.loyerDu} format={formaterDH} aide="mois à payer ou en retard" couleur={COULEURS.bleu} delai={60} />
      </GrilleKpi>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique className="lg:col-span-2" titre="Ventes et achats" description="Ce que vous encaissez au détail face à ce que vous commandez (DH)." hauteur={290}>
          <GrapheSurface
            donnees={m.serie}
            series={[
              { cle: 'ventes', nom: 'Ventes (DH)', couleur: COULEURS.vert },
              { cle: 'achats', nom: 'Achats (DH)', couleur: COULEURS.orangeClair },
            ]}
            format={formaterDH}
          />
        </CarteGraphique>
        <CarteGraphique titre="Statut de mes commandes" description="Cliquez une part pour filtrer la liste." hauteur={290} delai={80}>
          <GrapheDonut donnees={m.statuts} centre={{ libelle: 'commandes' }} selection={statutChoisi} onSelection={setStatutChoisi} />
        </CarteGraphique>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique titre="Produits les plus vendus" description="Chiffre d’affaires au détail (DH)." hauteur={280}>
          <GrapheBarres donnees={m.produitsVendus} horizontal series={[{ cle: 'ca', nom: 'Ventes (DH)', couleur: COULEURS.vertClair }]} format={formaterDH} />
        </CarteGraphique>
        <CarteGraphique titre="Stock face au seuil d’alerte" description="Quantités en kg." hauteur={280} delai={80}>
          <GrapheBarres
            donnees={m.stockVsSeuil}
            series={[
              { cle: 'stock', nom: 'Stock (kg)', couleur: COULEURS.vertClair },
              { cle: 'seuil', nom: 'Seuil (kg)', couleur: COULEURS.tomate },
            ]}
            format={(v) => `${formaterCompact(v)} kg`}
          />
        </CarteGraphique>
        <CarteGraphique titre="Ventes par jour de la semaine" description="Pour caler vos commandes." hauteur={280} delai={160}>
          <GrapheBarres donnees={m.parJour} series={[{ cle: 'ventes', nom: 'Ventes (DH)', couleur: COULEURS.orangeClair }]} format={formaterDH} />
        </CarteGraphique>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique titre="Dépenses par fournisseur" hauteur={240}>
          <GrapheBarres donnees={m.parFournisseur} horizontal series={[{ cle: 'depense', nom: 'Dépenses (DH)', couleur: COULEURS.orange }]} format={formaterDH} largeurEtiquette={110} />
        </CarteGraphique>
        <CarteGraphique titre="Mes loyers" hauteur={240} delai={80}>
          <GrapheDonut donnees={m.loyersStatuts} centre={{ libelle: 'mois' }} />
        </CarteGraphique>
        <Carte titre="Meilleures offres du moment" description="Classées par qualité, tous fournisseurs confondus." delai={160}>
          {m.meilleures.length === 0 ? (
            <EtatVide>Aucune offre disponible.</EtatVide>
          ) : (
            <Reveal>
              <ul className="space-y-2.5">
                {m.meilleures.map((offre) => (
                  <li key={offre.id} className="flex items-center gap-3">
                    <VignetteOffre offre={offre} className="h-11 w-11" />
                    <div className="min-w-0 flex-1">
                      <p className="truncate text-sm font-semibold text-encre-900">{offre.produit?.nom}</p>
                      <p className="text-xs text-encre-500">
                        <span className="text-terre-500"><Etoiles qualite={offre.qualite} /></span> {LIBELLES_QUALITE[offre.qualite]}
                      </p>
                    </div>
                    <p className="text-sm font-bold text-souk-800">{formaterMontant(offre.prix_kg)}</p>
                  </li>
                ))}
              </ul>
              {onOuvrirCatalogue ? (
                <button type="button" onClick={onOuvrirCatalogue} className={`${classesBoutonSecondaire} mt-4 w-full`}>
                  Voir tout le catalogue
                </button>
              ) : null}
            </Reveal>
          )}
        </Carte>
      </div>

      <DernieresCommandes commandes={m.achatsActuels} statutSelectionne={statutChoisi} onEffacer={() => setStatutChoisi(null)} colonnes={['fournisseur']} titre="Mes dernières commandes" />
    </EnveloppeDashboard>
  );
}
