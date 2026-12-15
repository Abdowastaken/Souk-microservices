import { useMemo, useState } from 'react';
import { commandesApi } from '../../api/commandesApi';
import { marcheApi } from '../../api/marcheApi';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_MOTIF,
  LIBELLES_STATUT_COMMANDE,
  LIBELLES_STATUT_RECLAMATION,
  formaterMontant,
  moisCourant,
} from '../../i18n/libelles';
import {
  PERIODES,
  compterPar,
  estValorisee,
  formaterDH,
  formaterEntier,
  formaterPourcent,
  grilleActivite,
  montantCommande,
  num,
  parPeriode,
  pourcentage,
  serieTemporelle,
  sommer,
  sommerPar,
  variation,
} from '../../lib/analytique';
import { demoResponsable } from '../../lib/donneesDemo';
import { Badge, Carte, EtatVide } from '../../components/ui';
import { Reveal } from '../../components/Reveal';
import { EnveloppeDashboard } from '../../components/dashboard/EnveloppeDashboard';
import {
  BarreDonnee,
  CarteChaleur,
  CarteGraphique,
  GrapheBarres,
  GrapheDonut,
  GrapheSurface,
  Jauge,
  Kpi,
} from '../../components/dashboard/Graphiques';
import { BarreSeuil, DernieresCommandes, GrilleKpi } from '../../components/dashboard/PartiesCommunes';
import { COULEUR_STATUT_COMMANDE, COULEURS } from '../../components/dashboard/palette';
import { classesTableau, classesTd, classesTh } from '../../styles/ui';

const demoFixe = demoResponsable();
const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
const COULEUR_RECLAMATION = { ouverte: COULEURS.ambre, contestee: COULEURS.orangeClair, validee: COULEURS.tomate, rejetee: COULEURS.encre };

export function DashboardSection({ marcheId }) {
  const [periode, setPeriode] = useState('30j');
  const [demo, setDemo] = useState(false);
  const [statutChoisi, setStatutChoisi] = useState(null);

  const marche = useRequete(`dash-r-marche-${marcheId}`, () => marcheApi.detailMarche(marcheId));
  const boutiques = useRequete(`dash-r-boutiques-${marcheId}`, () => marcheApi.listerBoutiques(marcheId));
  const loyers = useRequete(`dash-r-loyers-${marcheId}`, () => marcheApi.listerLoyers(marcheId));
  const commandes = useRequete('dash-r-commandes', () => commandesApi.listerCommandes());
  const reclamations = useRequete('dash-r-reclamations', () => commandesApi.listerReclamations());

  const fournisseursIds = useMemo(
    () => [...new Set((commandes.donnees ?? []).map((c) => c.fournisseur_id))].slice(0, 12),
    [commandes.donnees],
  );
  const etats = useRequete(`dash-r-etats-${marcheId}-${fournisseursIds.join(',')}`, () =>
    Promise.all(fournisseursIds.map((id) => commandesApi.etatStrikes(id, marcheId))),
  );

  const donnees = useMemo(
    () =>
      demo
        ? demoFixe
        : {
            marche: marche.donnees ?? {},
            boutiques: boutiques.donnees ?? [],
            loyers: loyers.donnees ?? [],
            commandes: commandes.donnees ?? [],
            reclamations: reclamations.donnees ?? [],
            etats: etats.donnees ?? [],
          },
    [demo, marche.donnees, boutiques.donnees, loyers.donnees, commandes.donnees, reclamations.donnees, etats.donnees],
  );

  const jours = PERIODES.find((p) => p.cle === periode).jours;

  const m = useMemo(() => {
    const occupees = donnees.boutiques.filter((b) => b.statut === 'occupee').length;
    const tolerance = num(donnees.marche.tolerance_poids_pct) || 2;

    const mois = moisCourant();
    const loyersMois = donnees.loyers.filter((l) => String(l.mois).slice(0, 7) === mois);
    const attendu = sommer(loyersMois, (l) => l.montant);
    const encaisse = sommer(loyersMois.filter((l) => l.statut === 'paye'), (l) => l.montant);
    const enRetard = donnees.loyers.filter((l) => l.statut === 'en_retard');

    const parMois = new Map();
    for (const l of donnees.loyers) {
      const cle = String(l.mois).slice(0, 7);
      const ligne = parMois.get(cle) ?? { cle, paye: 0, a_payer: 0, en_retard: 0 };
      ligne[l.statut] += num(l.montant);
      parMois.set(cle, ligne);
    }
    const loyersParMois = [...parMois.values()]
      .sort((a, b) => a.cle.localeCompare(b.cle))
      .slice(-6)
      .map((l) => ({ ...l, libelle: MOIS[Number(l.cle.slice(5)) - 1] }));

    const retardParBoutique = sommerPar(enRetard, (l) => l.boutique?.numero ?? `#${l.boutique_id}`, (l) => l.montant, 6)
      .map((r) => ({ libelle: r.cle, montant: Math.round(r.valeur) }));

    const { actuel, precedent } = parPeriode(donnees.commandes, (c) => c.created_at, jours);
    const valorisees = actuel.filter(estValorisee);
    const affaires = sommer(valorisees, montantCommande);
    const affairesPrec = sommer(precedent.filter(estValorisee), montantCommande);

    const serie = serieTemporelle(donnees.commandes, (c) => c.created_at, jours, (lot) => ({
      ca: Math.round(sommer(lot.filter(estValorisee), montantCommande)),
      commandes: lot.length,
    }));
    const statuts = compterPar(actuel, (c) => c.statut).map((s) => ({
      cle: s.cle, nom: LIBELLES_STATUT_COMMANDE[s.cle] ?? s.cle, valeur: s.valeur, couleur: COULEUR_STATUT_COMMANDE[s.cle],
    }));

    const ouvertes = donnees.reclamations.filter((r) => ['ouverte', 'contestee'].includes(r.statut)).length;
    const statutsRec = compterPar(donnees.reclamations, (r) => r.statut).map((r) => ({
      cle: r.cle, nom: LIBELLES_STATUT_RECLAMATION[r.cle] ?? r.cle, valeur: r.valeur, couleur: COULEUR_RECLAMATION[r.cle],
    }));
    const motifs = compterPar(donnees.reclamations, (r) => r.motif).map((r) => ({
      libelle: LIBELLES_MOTIF[r.cle] ?? r.cle, reclamations: r.valeur,
    }));

    // Histogramme des écarts de poids (tranches de 2 %), repère = tolérance du marché
    const tranches = [0, 2, 4, 6, 8, 10, 12].map((debut) => ({
      libelle: `${debut}–${debut + 2} %`,
      debut,
      reclamations: donnees.reclamations.filter((r) => num(r.ecart_pct) >= debut && num(r.ecart_pct) < debut + 2).length,
    }));

    // Fiabilité = 100 − 12 × strikes actifs − 50 × taux de litige (borné 0–100)
    const parFournisseur = new Map();
    for (const c of actuel.filter(estValorisee)) {
      const f = parFournisseur.get(c.fournisseur_id) ?? { id: c.fournisseur_id, volume: 0, commandes: 0, litiges: 0 };
      f.volume += montantCommande(c);
      f.commandes += 1;
      f.litiges += c.statut === 'litige' ? 1 : 0;
      parFournisseur.set(c.fournisseur_id, f);
    }
    const etatDe = new Map(donnees.etats.map((e) => [String(e.fournisseur_id), e]));
    const classement = [...parFournisseur.values()]
      .map((f) => {
        const e = etatDe.get(String(f.id));
        const strikes = num(e?.strikes_actifs);
        const fiabilite = Math.max(0, Math.min(100, 100 - 12 * strikes - 50 * (f.litiges / Math.max(1, f.commandes))));

        return { ...f, strikes, seuilAlerte: num(e?.seuil_alerte_strikes) || 3, seuilMax: num(e?.seuil_suspension_strikes) || 5, fiabilite };
      })
      .sort((a, b) => b.volume - a.volume)
      .slice(0, 6);

    const enAlerte = donnees.etats.filter((e) => e.alerte).length;

    return {
      boutiquesTotal: donnees.boutiques.length, occupees, tolerance,
      attendu, encaisse, recouvrement: pourcentage(encaisse, attendu),
      retards: enRetard.length, montantRetard: sommer(enRetard, (l) => l.montant),
      loyersParMois, retardParBoutique,
      actuel, affaires, affairesPrec, serie, statuts, ouvertes, statutsRec, motifs, tranches, classement, enAlerte,
      occupation: [
        { cle: 'occupee', nom: 'Occupées', valeur: occupees, couleur: COULEURS.vertClair },
        { cle: 'libre', nom: 'Libres', valeur: donnees.boutiques.length - occupees, couleur: COULEURS.encrePale },
      ],
      chaleur: grilleActivite(donnees.commandes, (c) => c.created_at, 12),
    };
  }, [donnees, jours]);

  const chargement = commandes.chargement || boutiques.chargement;
  const vide = donnees.boutiques.length === 0 && donnees.commandes.length === 0 && donnees.loyers.length === 0;

  return (
    <EnveloppeDashboard
      titre={`Pilotage du marché${donnees.marche?.nom ? ` · ${donnees.marche.nom}` : ''}`}
      periode={periode}
      onPeriode={setPeriode}
      demo={demo}
      onDemo={setDemo}
      vide={vide}
      chargement={chargement}
      erreurs={[boutiques.erreur, loyers.erreur, commandes.erreur, reclamations.erreur]}
    >
      <GrilleKpi>
        <Kpi libelle="Occupation des boutiques" icone="boutique" valeur={pourcentage(m.occupees, m.boutiquesTotal)} format={(v) => formaterPourcent(v)} aide={`${m.occupees} occupées sur ${m.boutiquesTotal}`} couleur={COULEURS.vert} />
        <Kpi libelle="Loyers encaissés (mois)" icone="argent" valeur={m.encaisse} format={formaterDH} aide={`sur ${formaterDH(m.attendu)} attendus`} couleur={COULEURS.vertClair} delai={60} />
        <Kpi libelle="Loyers en retard" icone="horloge" valeur={m.retards} aide={`${formaterDH(m.montantRetard)} à recouvrer`} deltaInverse couleur={m.retards ? COULEURS.tomate : COULEURS.vertClair} delai={120} />
        <Kpi libelle="Réclamations à traiter" icone="document" valeur={m.ouvertes} aide="ouvertes ou contestées" couleur={COULEURS.ambre} delai={180} />
        <Kpi libelle="Volume d’affaires" icone="tendance" valeur={m.affaires} format={formaterDH} delta={variation(m.affaires, m.affairesPrec)} aide="commandes acceptées" serie={m.serie} cleSerie="ca" couleur={COULEURS.orange} />
        <Kpi libelle="Commandes du marché" icone="panier" valeur={m.actuel.length} aide="sur la période" serie={m.serie} cleSerie="commandes" couleur={COULEURS.bleu} delai={60} />
        <Kpi libelle="Fournisseurs en alerte" icone="alerte" valeur={m.enAlerte} aide="seuil d’alerte atteint" deltaInverse couleur={m.enAlerte ? COULEURS.orangeClair : COULEURS.vertClair} delai={120} />
        <Kpi libelle="Tolérance de pesée" icone="bouclier" valeur={m.tolerance} format={(v) => formaterPourcent(v, 1)} decimales={1} aide="règle du marché" couleur={COULEURS.encre} delai={180} />
      </GrilleKpi>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique titre="Occupation des boutiques" hauteur={250}>
          <GrapheDonut donnees={m.occupation} centre={{ libelle: 'boutiques', valeur: formaterEntier(m.boutiquesTotal) }} />
        </CarteGraphique>
        <CarteGraphique titre="Recouvrement des loyers du mois" description="Part des loyers déjà payés." hauteur={250} delai={80}>
          <Jauge valeur={m.recouvrement} libelle="recouvré" />
        </CarteGraphique>
        <CarteGraphique titre="Loyers sur 6 mois" description="Montants par statut (DH)." hauteur={250} delai={160}>
          <GrapheBarres
            donnees={m.loyersParMois}
            empile
            series={[
              { cle: 'paye', nom: 'Payés', couleur: COULEURS.vertClair },
              { cle: 'a_payer', nom: 'À payer', couleur: COULEURS.ambre },
              { cle: 'en_retard', nom: 'En retard', couleur: COULEURS.tomate },
            ]}
            format={formaterDH}
          />
        </CarteGraphique>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique className="lg:col-span-2" titre="Activité commerciale du marché" description="Chiffre d’affaires des commandes acceptées (DH)." hauteur={280}>
          <GrapheSurface donnees={m.serie} series={[{ cle: 'ca', nom: 'Volume d’affaires (DH)', couleur: COULEURS.orange }]} format={formaterDH} />
        </CarteGraphique>
        <CarteGraphique titre="Statut des commandes" description="Cliquez une part pour filtrer la liste." hauteur={280} delai={80}>
          <GrapheDonut donnees={m.statuts} centre={{ libelle: 'commandes' }} selection={statutChoisi} onSelection={setStatutChoisi} />
        </CarteGraphique>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <Carte titre="Fiabilité des fournisseurs" description="Indice = 100 − 12 × strikes actifs − 50 × taux de litige." className="lg:col-span-2">
          {m.classement.length === 0 ? (
            <EtatVide>Aucun fournisseur actif sur la période.</EtatVide>
          ) : (
            <div className="overflow-x-auto">
              <table className={classesTableau}>
                <thead>
                  <tr>
                    <th className={classesTh}>Fournisseur</th>
                    <th className={classesTh}>Volume</th>
                    <th className={classesTh}>Strikes</th>
                    <th className={classesTh}>Fiabilité</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-encre-100">
                  {m.classement.map((f) => (
                    <tr key={f.id}>
                      <td className={classesTd}><span className="font-semibold text-encre-900">#{f.id}</span></td>
                      <td className={classesTd}>{formaterMontant(f.volume)}</td>
                      <td className={classesTd}>
                        <Badge ton={f.strikes >= f.seuilMax ? 'danger' : f.strikes >= f.seuilAlerte ? 'alerte' : 'succes'}>{f.strikes} / {f.seuilMax}</Badge>
                      </td>
                      <td className={classesTd}>
                        <BarreDonnee valeur={f.fiabilite} max={100} texte={`${Math.round(f.fiabilite)} / 100`} couleur={f.fiabilite >= 75 ? COULEURS.vertClair : f.fiabilite >= 50 ? COULEURS.ambre : COULEURS.tomate} />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Carte>
        <Carte titre="Strikes à surveiller" description="Fournisseurs du marché.">
          {donnees.etats.length === 0 ? (
            <EtatVide>Aucun suivi disponible.</EtatVide>
          ) : (
            <Reveal className="space-y-4">
              {[...donnees.etats].sort((a, b) => num(b.strikes_actifs) - num(a.strikes_actifs)).slice(0, 5).map((e) => (
                <BarreSeuil key={e.fournisseur_id} libelle={`Fournisseur #${e.fournisseur_id}`} valeur={num(e.strikes_actifs)} alerte={num(e.seuil_alerte_strikes)} max={num(e.seuil_suspension_strikes)} />
              ))}
            </Reveal>
          )}
        </Carte>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique titre="Écarts de poids constatés" description={`Réclamations par tranche d’écart. Tolérance du marché : ${formaterPourcent(m.tolerance, 1)}.`} hauteur={240}>
          <GrapheBarres donnees={m.tranches} series={[{ cle: 'reclamations', nom: 'Réclamations', couleur: COULEURS.orangeClair }]} />
        </CarteGraphique>
        <CarteGraphique titre="Réclamations par motif" hauteur={240} delai={80}>
          <GrapheBarres donnees={m.motifs} series={[{ cle: 'reclamations', nom: 'Réclamations', couleur: COULEURS.tomate }]} />
        </CarteGraphique>
        <CarteGraphique titre="Issue des réclamations" hauteur={240} delai={160}>
          <GrapheDonut donnees={m.statutsRec} centre={{ libelle: 'réclamations' }} />
        </CarteGraphique>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique titre="Loyers en retard par boutique" description="Montants impayés cumulés (DH)." hauteur={220}>
          <GrapheBarres donnees={m.retardParBoutique} horizontal series={[{ cle: 'montant', nom: 'Impayé (DH)', couleur: COULEURS.tomate }]} format={formaterDH} largeurEtiquette={60} />
        </CarteGraphique>
        <Carte className="lg:col-span-2" titre="Activité des 12 dernières semaines" description="Commandes passées dans le marché, jour par jour." delai={80}>
          <Reveal>
            <CarteChaleur grille={m.chaleur} />
          </Reveal>
        </Carte>
      </div>

      <DernieresCommandes commandes={m.actuel} statutSelectionne={statutChoisi} onEffacer={() => setStatutChoisi(null)} colonnes={['fournisseur']} />
    </EnveloppeDashboard>
  );
}
