import { useMemo, useState } from 'react';
import { authApi } from '../../api/authApi';
import { commandesApi } from '../../api/commandesApi';
import { marcheApi } from '../../api/marcheApi';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_ROLE,
  LIBELLES_STATUT_COMMANDE,
  LIBELLES_TYPE_FOURNISSEUR,
  LIBELLES_VALIDATION,
  formaterDate,
} from '../../i18n/libelles';
import {
  PERIODES,
  compterPar,
  estValorisee,
  formaterCompact,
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
import { demoAdmin } from '../../lib/donneesDemo';
import { Badge, Carte, EtatVide } from '../../components/ui';
import { Reveal } from '../../components/Reveal';
import { EnveloppeDashboard } from '../../components/dashboard/EnveloppeDashboard';
import {
  BarreDonnee,
  CarteChaleur,
  CarteGraphique,
  GrapheBarres,
  GrapheCombine,
  GrapheDonut,
  GrapheSurface,
  Kpi,
} from '../../components/dashboard/Graphiques';
import { DernieresCommandes, GrilleKpi } from '../../components/dashboard/PartiesCommunes';
import { COULEUR_STATUT_COMMANDE, COULEURS } from '../../components/dashboard/palette';
import { classesTableau, classesTd, classesTh } from '../../styles/ui';

const demoFixe = demoAdmin();
const COULEUR_ROLE = {
  marchand: COULEURS.vertClair,
  fournisseur: COULEURS.orangeClair,
  responsable: COULEURS.bleu,
  admin: COULEURS.vert,
};
const COULEUR_VALIDATION = { valide: COULEURS.vertClair, en_attente: COULEURS.ambre, refuse: COULEURS.tomate };
const JOUR = 86_400_000;

export function DashboardSection() {
  const [periode, setPeriode] = useState('30j');
  const [demo, setDemo] = useState(false);
  const [statutChoisi, setStatutChoisi] = useState(null);
  const [roleChoisi, setRoleChoisi] = useState(null);

  const marches = useRequete('dash-a-marches', () => marcheApi.listerMarches());
  const utilisateurs = useRequete('dash-a-utilisateurs', () => authApi.listerUtilisateurs());
  const fournisseurs = useRequete('dash-a-fournisseurs', async () => {
    const [enAttente, valide, refuse] = await Promise.all([
      authApi.listerFournisseurs('en_attente'),
      authApi.listerFournisseurs('valide'),
      authApi.listerFournisseurs('refuse'),
    ]);

    return { en_attente: enAttente, valide, refuse };
  });
  const commandes = useRequete('dash-a-commandes', () => commandesApi.listerCommandes());

  const cleMarches = (marches.donnees ?? []).map((x) => x.id).join(',');
  const abonnements = useRequete(`dash-a-abonnements-${cleMarches}`, async () => {
    const listes = await Promise.all((marches.donnees ?? []).map((x) => marcheApi.listerAbonnements(x.id)));

    return listes.flat();
  });

  const donnees = useMemo(
    () =>
      demo
        ? demoFixe
        : {
            marches: marches.donnees ?? [],
            utilisateurs: utilisateurs.donnees ?? [],
            fournisseurs: fournisseurs.donnees ?? { en_attente: [], valide: [], refuse: [] },
            abonnements: abonnements.donnees ?? [],
            commandes: commandes.donnees ?? [],
          },
    [demo, marches.donnees, utilisateurs.donnees, fournisseurs.donnees, abonnements.donnees, commandes.donnees],
  );

  const jours = PERIODES.find((p) => p.cle === periode).jours;

  const m = useMemo(() => {
    const nomMarche = new Map(donnees.marches.map((x) => [String(x.id), x.nom]));
    const libMarche = (id) => nomMarche.get(String(id)) ?? `Marché #${id}`;

    const { actuel, precedent } = parPeriode(donnees.commandes, (c) => c.created_at, jours);
    const valorisees = actuel.filter(estValorisee);
    const valoriseesPrec = precedent.filter(estValorisee);
    const affaires = sommer(valorisees, montantCommande);
    const affairesPrec = sommer(valoriseesPrec, montantCommande);

    const inscrits = parPeriode(donnees.utilisateurs, (u) => u.cree_le, jours);
    const total = donnees.utilisateurs.length;
    const suspendus = donnees.utilisateurs.filter((u) => u.statut === 'suspendu').length;

    const marchesActifs = donnees.marches.filter((x) => x.statut === 'actif').length;
    const abonnementsActifs = donnees.abonnements.filter((a) => a.statut === 'actif');
    const revenus = sommer(abonnementsActifs, (a) => a.montant);

    const toutesFournisseurs = [
      ...donnees.fournisseurs.valide,
      ...donnees.fournisseurs.en_attente,
      ...donnees.fournisseurs.refuse,
    ];

    const parRole = compterPar(donnees.utilisateurs, (u) => u.role).map((r) => ({
      cle: r.cle,
      nom: LIBELLES_ROLE[r.cle] ?? r.cle,
      valeur: r.valeur,
      couleur: COULEUR_ROLE[r.cle],
    }));

    // Inscriptions mensuelles + cumul (filtrables par rôle depuis le donut)
    const sources = roleChoisi ? donnees.utilisateurs.filter((u) => u.role === roleChoisi) : donnees.utilisateurs;
    const debutFenetre = Date.now() - 365 * JOUR;
    let cumul = sources.filter((u) => new Date(u.cree_le).getTime() < debutFenetre).length;
    const croissance = serieTemporelle(sources, (u) => u.cree_le, 365, (lot) => {
      cumul += lot.length;

      return { inscrits: lot.length, cumul };
    });

    const serieAffaires = serieTemporelle(donnees.commandes, (c) => c.created_at, jours, (lot) => ({
      ca: Math.round(sommer(lot.filter(estValorisee), montantCommande)),
      commandes: lot.length,
    }));

    const statuts = compterPar(actuel, (c) => c.statut).map((s) => ({
      cle: s.cle,
      nom: LIBELLES_STATUT_COMMANDE[s.cle] ?? s.cle,
      valeur: s.valeur,
      couleur: COULEUR_STATUT_COMMANDE[s.cle],
    }));

    const caParMarche = sommerPar(valorisees, (c) => libMarche(c.marche_id), montantCommande, 6)
      .map((p) => ({ libelle: p.cle, ca: Math.round(p.valeur) }));

    const topFournisseurs = sommerPar(valorisees, (c) => c.fournisseur_id, montantCommande, 6);
    const maxTop = Math.max(1, ...topFournisseurs.map((f) => f.valeur));

    const validations = ['valide', 'en_attente', 'refuse'].map((cle) => ({
      cle,
      nom: LIBELLES_VALIDATION[cle],
      valeur: donnees.fournisseurs[cle].length,
      couleur: COULEUR_VALIDATION[cle],
    })).filter((v) => v.valeur > 0);

    const parType = compterPar(donnees.fournisseurs.valide, (f) => f.type).map((t) => ({
      libelle: LIBELLES_TYPE_FOURNISSEUR[t.cle] ?? t.cle,
      fournisseurs: t.valeur,
    }));
    const parVille = compterPar(toutesFournisseurs, (f) => f.ville ?? 'Non renseignée').slice(0, 7).map((v) => ({
      libelle: v.cle,
      fournisseurs: v.valeur,
    }));

    const revenusParMarche = sommerPar(donnees.abonnements.filter((a) => a.statut !== 'annule'), (a) => libMarche(a.marche_id), (a) => a.montant)
      .map((r) => ({ libelle: r.cle, revenus: Math.round(r.valeur) }));

    const echeances = echeancesAbonnements(donnees.abonnements, libMarche);

    return {
      actuel, affaires, affairesPrec, total, suspendus, marchesActifs, revenus,
      nouveaux: inscrits.actuel.length, nouveauxPrec: inscrits.precedent.length,
      aValider: donnees.fournisseurs.en_attente.length,
      tauxLitige: pourcentage(
        actuel.filter((c) => c.statut === 'litige').length,
        actuel.filter((c) => ['receptionnee', 'litige'].includes(c.statut)).length,
      ),
      parRole, croissance, serieAffaires, statuts, caParMarche, topFournisseurs, maxTop,
      validations, parType, parVille, revenusParMarche, echeances,
      chaleur: grilleActivite(donnees.commandes, (c) => c.created_at, 12),
    };
  }, [donnees, jours, roleChoisi]);

  const chargement = marches.chargement || utilisateurs.chargement || commandes.chargement;
  const vide = donnees.utilisateurs.length === 0 && donnees.commandes.length === 0 && donnees.marches.length === 0;

  return (
    <EnveloppeDashboard
      titre="Vue d’ensemble de la plateforme"
      periode={periode}
      onPeriode={setPeriode}
      demo={demo}
      onDemo={setDemo}
      vide={vide}
      chargement={chargement}
      erreurs={[marches.erreur, utilisateurs.erreur, fournisseurs.erreur, commandes.erreur]}
    >
      <GrilleKpi>
        <Kpi libelle="Volume d’affaires" icone="argent" valeur={m.affaires} format={formaterDH} delta={variation(m.affaires, m.affairesPrec)} aide="commandes acceptées" serie={m.serieAffaires} cleSerie="ca" couleur={COULEURS.vert} />
        <Kpi libelle="Commandes" icone="panier" valeur={m.actuel.length} aide={`${m.actuel.filter(estValorisee).length} acceptées`} serie={m.serieAffaires} cleSerie="commandes" couleur={COULEURS.orange} delai={60} />
        <Kpi libelle="Utilisateurs" icone="utilisateurs" valeur={m.total} delta={variation(m.nouveaux, m.nouveauxPrec)} aide={`+${m.nouveaux} sur la période`} couleur={COULEURS.bleu} delai={120} />
        <Kpi libelle="Marchés actifs" icone="boutique" valeur={m.marchesActifs} format={(v) => `${formaterEntier(v)} / ${donnees.marches.length}`} aide="marchés ouverts" couleur={COULEURS.vertClair} delai={180} />
        <Kpi libelle="Fournisseurs à valider" icone="alerte" valeur={m.aValider} aide={m.aValider ? 'dossiers en attente' : 'aucun dossier en attente'} deltaInverse couleur={m.aValider ? COULEURS.ambre : COULEURS.vertClair} />
        <Kpi libelle="Revenus d’abonnements" icone="carte" valeur={m.revenus} format={formaterDH} aide="abonnements actifs" couleur={COULEURS.orangeClair} delai={60} />
        <Kpi libelle="Taux de litige" icone="bouclier" valeur={m.tauxLitige} format={(v) => formaterPourcent(v, 1)} decimales={1} aide="litiges / commandes réceptionnées" deltaInverse couleur={COULEURS.tomate} delai={120} />
        <Kpi libelle="Comptes suspendus" icone="alerte" valeur={m.suspendus} aide={`sur ${m.total} comptes`} couleur={COULEURS.encre} delai={180} />
      </GrilleKpi>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique className="lg:col-span-2" titre="Volume d’affaires de la plateforme" description="Chiffre d’affaires des commandes acceptées (DH)." hauteur={290}>
          <GrapheSurface donnees={m.serieAffaires} series={[{ cle: 'ca', nom: 'Volume d’affaires (DH)', couleur: COULEURS.vert }]} format={formaterDH} />
        </CarteGraphique>
        <CarteGraphique titre="Statut des commandes" description="Cliquez une part pour filtrer la liste en bas de page." hauteur={290} delai={80}>
          <GrapheDonut donnees={m.statuts} centre={{ libelle: 'commandes' }} selection={statutChoisi} onSelection={setStatutChoisi} />
        </CarteGraphique>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique titre="Utilisateurs par rôle" description="Cliquez un rôle : la courbe de droite se filtre." hauteur={270}>
          <GrapheDonut donnees={m.parRole} centre={{ libelle: 'comptes' }} selection={roleChoisi} onSelection={setRoleChoisi} />
        </CarteGraphique>
        <CarteGraphique className="lg:col-span-2" titre={`Inscriptions sur 12 mois${roleChoisi ? ` · ${LIBELLES_ROLE[roleChoisi]}` : ''}`} description="Barres : nouveaux comptes du mois. Courbe : total cumulé." hauteur={270} delai={80}>
          <GrapheCombine donnees={m.croissance} barres={{ cle: 'inscrits', nom: 'Nouveaux comptes', couleur: COULEURS.vertClair }} courbe={{ cle: 'cumul', nom: 'Total cumulé', couleur: COULEURS.bleu }} />
        </CarteGraphique>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique titre="Validation des fournisseurs" hauteur={230}>
          <GrapheDonut donnees={m.validations} centre={{ libelle: 'dossiers' }} />
        </CarteGraphique>
        <CarteGraphique titre="Fournisseurs validés par type" hauteur={230} delai={80}>
          <GrapheBarres donnees={m.parType} cleX="libelle" series={[{ cle: 'fournisseurs', nom: 'Fournisseurs', couleur: COULEURS.orangeClair }]} />
        </CarteGraphique>
        <CarteGraphique titre="Fournisseurs par ville" hauteur={230} delai={160}>
          <GrapheBarres donnees={m.parVille} cleX="libelle" horizontal series={[{ cle: 'fournisseurs', nom: 'Fournisseurs', couleur: COULEURS.vert }]} largeurEtiquette={80} />
        </CarteGraphique>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <CarteGraphique titre="Activité par marché" description="Chiffre d’affaires des commandes acceptées (DH)." hauteur={260}>
          <GrapheBarres donnees={m.caParMarche} cleX="libelle" horizontal series={[{ cle: 'ca', nom: 'CA (DH)', couleur: COULEURS.vertClair }]} format={formaterDH} largeurEtiquette={130} />
        </CarteGraphique>
        <CarteGraphique titre="Revenus d’abonnements par marché" description="Montants enregistrés (DH)." hauteur={260} delai={80}>
          <GrapheBarres donnees={m.revenusParMarche} cleX="libelle" series={[{ cle: 'revenus', nom: 'Abonnements (DH)', couleur: COULEURS.orangeClair }]} format={formaterDH} />
        </CarteGraphique>
        <Carte titre="Échéances d’abonnement" description="Marchés classés par fin d’abonnement la plus proche." delai={160}>
          {m.echeances.length === 0 ? (
            <EtatVide>Aucun abonnement enregistré.</EtatVide>
          ) : (
            <ul className="space-y-3">
              {m.echeances.slice(0, 5).map((e) => (
                <li key={e.id}>
                  <div className="flex items-baseline justify-between text-sm">
                    <span className="font-semibold text-encre-800">{e.marche}</span>
                    <Badge ton={e.joursRestants < 0 ? 'danger' : e.joursRestants < 30 ? 'alerte' : 'succes'}>
                      {e.joursRestants < 0 ? 'Expiré' : `${e.joursRestants} j restants`}
                    </Badge>
                  </div>
                  <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-encre-100">
                    <div
                      className="pousse-x h-full rounded-full"
                      style={{ width: `${e.avancement}%`, background: e.joursRestants < 30 ? COULEURS.orangeClair : COULEURS.vertClair }}
                    />
                  </div>
                  <p className="mt-0.5 text-[11px] text-encre-500">Fin le {formaterDate(e.fin)}</p>
                </li>
              ))}
            </ul>
          )}
        </Carte>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        <Carte titre="Top fournisseurs" description="Chiffre d’affaires sur la période.">
          {m.topFournisseurs.length === 0 ? (
            <EtatVide>Aucune commande acceptée sur la période.</EtatVide>
          ) : (
            <div className="overflow-x-auto">
              <table className={classesTableau}>
                <thead>
                  <tr>
                    <th className={classesTh}>Rang</th>
                    <th className={classesTh}>Fournisseur</th>
                    <th className={classesTh}>CA</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-encre-100">
                  {m.topFournisseurs.map((f, i) => (
                    <tr key={f.cle}>
                      <td className={classesTd}><span className="font-bold text-souk-800">{i + 1}</span></td>
                      <td className={classesTd}>#{f.cle}</td>
                      <td className={classesTd}><BarreDonnee valeur={f.valeur} max={m.maxTop} texte={formaterCompact(f.valeur)} couleur={i === 0 ? COULEURS.orangeClair : COULEURS.vertClair} /></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Carte>
        <Carte className="lg:col-span-2" titre="Activité des 12 dernières semaines" description="Commandes passées sur la plateforme, jour par jour." delai={80}>
          <Reveal>
            <CarteChaleur grille={m.chaleur} />
          </Reveal>
        </Carte>
      </div>

      <DernieresCommandes commandes={m.actuel} statutSelectionne={statutChoisi} onEffacer={() => setStatutChoisi(null)} colonnes={['marche', 'fournisseur']} />
    </EnveloppeDashboard>
  );
}

/** Abonnements triés par échéance, avec jours restants et avancement dans la durée. */
function echeancesAbonnements(liste, libMarche) {
  const maintenant = Date.now();

  return liste
    .filter((a) => a.statut !== 'annule')
    .map((a) => {
      const debut = new Date(a.date_debut).getTime();
      const fin = new Date(a.date_fin).getTime();
      const duree = Math.max(1, fin - debut);

      return {
        id: a.id,
        marche: libMarche(a.marche_id),
        fin: a.date_fin,
        joursRestants: Math.ceil((fin - maintenant) / JOUR),
        avancement: Math.max(4, Math.min(100, ((maintenant - debut) / duree) * 100)),
        montant: num(a.montant),
      };
    })
    .sort((a, b) => a.joursRestants - b.joursRestants);
}
