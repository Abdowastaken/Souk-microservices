import { useMemo, useState } from 'react';
import { catalogueApi } from '../../api/catalogueApi';
import { commandesApi } from '../../api/commandesApi';
import { useAuth } from '../../context/AuthContext';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_MOTIF,
  LIBELLES_QUALITE,
  LIBELLES_STATUT_COMMANDE,
  formaterKg,
} from '../../i18n/libelles';
import {
  PERIODES,
  estValorisee,
  formaterDH,
  formaterEntier,
  formaterPourcent,
  grilleActivite,
  libelleMarche,
  lignesDeCommandes,
  montantCommande,
  num,
  parPeriode,
  pourcentage,
  serieTemporelle,
  sommer,
  sommerPar,
  compterPar,
  variation,
  volumeCommande,
} from '../../lib/analytique';
import { demoFournisseur } from '../../lib/donneesDemo';
import { Carte } from '../../components/ui';
import { Reveal } from '../../components/Reveal';
import { EnveloppeDashboard } from '../../components/dashboard/EnveloppeDashboard';
import {
  CarteChaleur,
  CarteGraphique,
  Entonnoir,
  GrapheBarres,
  GrapheCombine,
  GrapheDonut,
  GrapheRadar,
  Jauge,
  Kpi,
} from '../../components/dashboard/Graphiques';
import { BarreSeuil, DernieresCommandes, GrilleKpi } from '../../components/dashboard/PartiesCommunes';
import { COULEUR_QUALITE, COULEUR_STATUT_COMMANDE, COULEURS } from '../../components/dashboard/palette';

const demoFixe = demoFournisseur();

export function DashboardSection() {
  const { utilisateur } = useAuth();
  const fournisseur = utilisateur?.fournisseur ?? null;
  const valide = fournisseur?.statut_validation === 'valide';

  const [periode, setPeriode] = useState('30j');
  const [demo, setDemo] = useState(false);
  const [statutChoisi, setStatutChoisi] = useState(null);

  const commandes = useRequete('dash-f-commandes', () =>
    valide ? commandesApi.listerCommandes() : Promise.resolve([]),
  );
  const offres = useRequete('dash-f-offres', () => catalogueApi.mesOffres());
  const reclamations = useRequete('dash-f-reclamations', () =>
    valide ? commandesApi.listerReclamations() : Promise.resolve([]),
  );

  const marchesIds = useMemo(
    () => [...new Set((commandes.donnees ?? []).map((c) => c.marche_id))],
    [commandes.donnees],
  );
  const cleMarches = marchesIds.join(',');
  const strikes = useRequete(`dash-f-strikes-${fournisseur?.id ?? ''}-${cleMarches}`, async () => {
    if (!fournisseur || !valide || marchesIds.length === 0) {
      return [];
    }

    return Promise.all(marchesIds.map((id) => commandesApi.etatStrikes(fournisseur.id, id)));
  });

  const donnees = useMemo(
    () =>
      demo
        ? demoFixe
        : {
            commandes: commandes.donnees ?? [],
            offres: offres.donnees?.offres ?? [],
            reclamations: reclamations.donnees ?? [],
            strikes: strikes.donnees ?? [],
          },
    [demo, commandes.donnees, offres.donnees, reclamations.donnees, strikes.donnees],
  );

  const jours = PERIODES.find((p) => p.cle === periode).jours;

  const m = useMemo(() => {
    const { actuel, precedent } = parPeriode(donnees.commandes, (c) => c.created_at, jours);
    const valorisees = actuel.filter(estValorisee);
    const valoriseesPrec = precedent.filter(estValorisee);

    const ca = sommer(valorisees, montantCommande);
    const caPrec = sommer(valoriseesPrec, montantCommande);
    const volume = sommer(valorisees, volumeCommande);
    const volumePrec = sommer(valoriseesPrec, volumeCommande);
    const encaisse = sommer(valorisees, (c) => c.montant_paye);

    const decidees = actuel.filter((c) => estValorisee(c) || c.statut === 'refusee');
    const tauxAcceptation = pourcentage(valorisees.length, decidees.length);
    const decideesPrec = precedent.filter((c) => estValorisee(c) || c.statut === 'refusee');
    const tauxAcceptationPrec = pourcentage(valoriseesPrec.length, decideesPrec.length);

    const serie = serieTemporelle(donnees.commandes, (c) => c.created_at, jours, (lot) => ({
      ca: Math.round(sommer(lot.filter(estValorisee), montantCommande)),
      commandes: lot.length,
      volume: Math.round(sommer(lot.filter(estValorisee), volumeCommande)),
    }));

    const statuts = compterPar(actuel, (c) => c.statut).map((s) => ({
      cle: s.cle,
      nom: LIBELLES_STATUT_COMMANDE[s.cle] ?? s.cle,
      valeur: s.valeur,
      couleur: COULEUR_STATUT_COMMANDE[s.cle],
    }));

    const topProduits = sommerPar(
      lignesDeCommandes(valorisees),
      (l) => l.produit_nom,
      (l) => num(l.quantite_kg) * num(l.prix_kg),
      8,
    ).map((p) => ({ libelle: p.cle, ca: Math.round(p.valeur) }));

    const parMarche = sommerPar(valorisees, (c) => libelleMarche(c.marche_id), montantCommande, 6).map((p) => ({
      libelle: p.cle,
      ca: Math.round(p.valeur),
    }));

    const livrees = actuel.filter((c) => ['livree', 'receptionnee', 'litige'].includes(c.statut));
    const payees = valorisees.filter((c) => c.statut_paiement === 'paye');
    const receptionnees = actuel.filter((c) => c.statut === 'receptionnee');
    const litiges = actuel.filter((c) => c.statut === 'litige');

    const offresVivantes = donnees.offres.filter((o) => o.statut !== 'retiree');
    const offresActives = donnees.offres.filter((o) => o.statut === 'active');
    const stockPropose = sommer(offresActives, (o) => o.quantite_disponible_kg);

    const strikeMax = donnees.strikes.reduce(
      (pire, s) => (num(s.strikes_actifs) / Math.max(1, num(s.seuil_suspension_strikes)) > pire.ratio
        ? { ratio: num(s.strikes_actifs) / Math.max(1, num(s.seuil_suspension_strikes)), valeur: num(s.strikes_actifs), seuil: num(s.seuil_suspension_strikes) }
        : pire),
      { ratio: 0, valeur: 0, seuil: 5 },
    );

    const radar = [
      { axe: 'Acceptation', valeur: tauxAcceptation },
      { axe: 'Conformité du poids', valeur: 100 - pourcentage(litiges.length, receptionnees.length + litiges.length) },
      { axe: 'Encaissement', valeur: pourcentage(encaisse, ca) },
      { axe: 'Offres actives', valeur: pourcentage(offresActives.length, offresVivantes.length) },
      { axe: 'Sans strike', valeur: 100 - strikeMax.ratio * 100 },
    ].map((r) => ({ ...r, valeur: Math.max(0, Math.min(100, Number.isFinite(r.valeur) ? r.valeur : 0)) }));

    const parQualite = ['extra', 'premiere', 'deuxieme'].map((q) => ({
      cle: q,
      nom: LIBELLES_QUALITE[q],
      valeur: offresActives.filter((o) => o.qualite === q).length,
      couleur: COULEUR_QUALITE[q],
    })).filter((q) => q.valeur > 0);

    const stockParProduit = sommerPar(offresActives, (o) => o.produit?.nom ?? `Produit #${o.produit_id}`, (o) => o.quantite_disponible_kg, 8)
      .map((p) => ({ libelle: p.cle, kg: Math.round(p.valeur) }));

    const motifs = compterPar(donnees.reclamations, (r) => r.motif).map((r) => ({
      libelle: LIBELLES_MOTIF[r.cle] ?? r.cle,
      reclamations: r.valeur,
    }));

    return {
      actuel,
      ca, caPrec, volume, volumePrec, encaisse,
      reste: ca - encaisse,
      tauxAcceptation, tauxAcceptationPrec,
      serie, statuts, topProduits, parMarche,
      entonnoir: [
        { libelle: 'Commandes reçues', valeur: actuel.length, couleur: COULEURS.encre },
        { libelle: 'Acceptées', valeur: valorisees.length, couleur: COULEURS.vertClair },
        { libelle: 'Livrées ou retirées', valeur: livrees.length, couleur: COULEURS.orangeClair },
        { libelle: 'Réceptionnées sans litige', valeur: receptionnees.length, couleur: COULEURS.vertVif },
        { libelle: 'Payées en totalité', valeur: payees.length, couleur: COULEURS.vert },
      ],
      radar, parQualite, stockParProduit, motifs, stockPropose,
      offresActives: offresActives.length,
      strikeMax,
      chaleur: grilleActivite(donnees.commandes, (c) => c.created_at, 12),
    };
  }, [donnees, jours]);

  const chargement = commandes.chargement || offres.chargement;
  const vide = donnees.commandes.length === 0 && donnees.offres.length === 0;

  return (
    <EnveloppeDashboard
      titre="Tableau de bord fournisseur"
      periode={periode}
      onPeriode={setPeriode}
      demo={demo}
      onDemo={setDemo}
      vide={vide}
      chargement={chargement}
      erreurs={[commandes.erreur, offres.erreur]}
    >
      <GrilleKpi>
        <Kpi libelle="Chiffre d’affaires" icone="argent" valeur={m.ca} format={formaterDH} delta={variation(m.ca, m.caPrec)} aide="vs période précédente" serie={m.serie} cleSerie="ca" couleur={COULEURS.vert} />
        <Kpi libelle="Commandes reçues" icone="panier" valeur={m.actuel.length} delta={variation(m.actuel.length, parPeriode(donnees.commandes, (c) => c.created_at, jours).precedent.length)} aide={`${m.actuel.filter(estValorisee).length} acceptées`} serie={m.serie} cleSerie="commandes" couleur={COULEURS.orange} delai={60} />
        <Kpi libelle="Volume vendu" icone="colis" valeur={m.volume} format={(v) => `${formaterEntier(v)} kg`} delta={variation(m.volume, m.volumePrec)} aide="commandes acceptées" serie={m.serie} cleSerie="volume" couleur={COULEURS.vertClair} delai={120} />
        <Kpi libelle="Taux d’acceptation" icone="ok" valeur={m.tauxAcceptation} format={(v) => formaterPourcent(v)} delta={variation(m.tauxAcceptation, m.tauxAcceptationPrec)} aide="acceptées / décidées" couleur={COULEURS.bleu} delai={180} />
        <Kpi libelle="Encaissé" icone="carte" valeur={m.encaisse} format={formaterDH} aide={`${formaterPourcent(pourcentage(m.encaisse, m.ca))} du chiffre d’affaires`} couleur={COULEURS.vert} delai={0} />
        <Kpi libelle="Reste à encaisser" icone="horloge" valeur={Math.max(0, m.reste)} format={formaterDH} aide="commandes acceptées non soldées" couleur={COULEURS.ambre} delai={60} />
        <Kpi libelle="Offres actives" icone="etoile" valeur={m.offresActives} aide={`${formaterEntier(m.stockPropose)} kg proposés`} couleur={COULEURS.orangeClair} delai={120} />
        <Kpi libelle="Strikes (pire marché)" icone="bouclier" valeur={m.strikeMax.valeur} format={(v) => `${formaterEntier(v)} / ${m.strikeMax.seuil}`} aide="seuil de suspension" deltaInverse couleur={m.strikeMax.valeur >= 3 ? COULEURS.tomate : COULEURS.vertClair} delai={180} />
      </GrilleKpi>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique className="lg:col-span-2" titre="Chiffre d’affaires et commandes" description="Barres : chiffre d’affaires (DH). Courbe : nombre de commandes reçues." hauteur={300}>
          <GrapheCombine donnees={m.serie} barres={{ cle: 'ca', nom: 'Chiffre d’affaires (DH)' }} courbe={{ cle: 'commandes', nom: 'Commandes' }} formatBarre={formaterDH} />
        </CarteGraphique>
        <CarteGraphique titre="Statut des commandes" description="Cliquez une part pour filtrer le tableau." hauteur={300} delai={80}>
          <GrapheDonut donnees={m.statuts} centre={{ libelle: 'commandes' }} selection={statutChoisi} onSelection={setStatutChoisi} />
        </CarteGraphique>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique titre="Produits qui rapportent le plus" description="Chiffre d’affaires par produit (DH)." hauteur={310}>
          <GrapheBarres donnees={m.topProduits} cleX="libelle" horizontal series={[{ cle: 'ca', nom: 'CA (DH)', couleur: COULEURS.vertClair }]} format={formaterDH} />
        </CarteGraphique>
        <Carte titre="Parcours d’une commande" description="Combien de commandes franchissent chaque étape." delai={80}>
          <Entonnoir etapes={m.entonnoir} />
        </Carte>
        <CarteGraphique titre="Profil de performance" description="Cinq indicateurs ramenés sur 100." hauteur={310} delai={160}>
          <GrapheRadar donnees={m.radar} nom="Votre score" />
        </CarteGraphique>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique titre="Mes offres par qualité" description="Offres actives." hauteur={240}>
          <GrapheDonut donnees={m.parQualite} centre={{ libelle: 'offres actives' }} />
        </CarteGraphique>
        <CarteGraphique className="lg:col-span-2" titre="Stock proposé par produit" description="Quantité disponible dans vos offres actives (kg)." hauteur={240} delai={80}>
          <GrapheBarres donnees={m.stockParProduit} cleX="libelle" series={[{ cle: 'kg', nom: 'Disponible (kg)', couleur: COULEURS.orangeClair }]} format={(v) => `${formaterKg(v, 0)} kg`} />
        </CarteGraphique>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <Carte titre="Strikes par marché" description="Le trait vertical marque le seuil d’alerte ; la barre pleine, la suspension possible.">
          {donnees.strikes.length === 0 ? (
            <p className="rounded-lg border border-dashed border-encre-300 px-4 py-6 text-center text-sm text-encre-500">Aucun marché suivi pour l’instant.</p>
          ) : (
            <Reveal className="space-y-4">
              {donnees.strikes.map((s) => (
                <BarreSeuil key={s.marche_id} libelle={libelleMarche(s.marche_id)} valeur={num(s.strikes_actifs)} alerte={num(s.seuil_alerte_strikes)} max={num(s.seuil_suspension_strikes)} />
              ))}
            </Reveal>
          )}
        </Carte>
        <CarteGraphique titre="Chiffre d’affaires par marché" description="Répartition de vos ventes (DH)." hauteur={220} delai={80}>
          <GrapheBarres donnees={m.parMarche} cleX="libelle" series={[{ cle: 'ca', nom: 'CA (DH)', couleur: COULEURS.vert }]} format={formaterDH} />
        </CarteGraphique>
        <CarteGraphique titre="Réclamations par motif" description="Toutes périodes confondues." hauteur={220} delai={160}>
          <GrapheBarres donnees={m.motifs} cleX="libelle" series={[{ cle: 'reclamations', nom: 'Réclamations', couleur: COULEURS.tomate }]} />
        </CarteGraphique>
      </div>

      <Carte titre="Activité des 12 dernières semaines" description="Une case = un jour ; plus elle est foncée, plus vous avez reçu de commandes.">
        <Reveal>
          <CarteChaleur grille={m.chaleur} />
        </Reveal>
      </Carte>

      <DernieresCommandes commandes={m.actuel} statutSelectionne={statutChoisi} onEffacer={() => setStatutChoisi(null)} colonnes={['marche']} />
    </EnveloppeDashboard>
  );
}
