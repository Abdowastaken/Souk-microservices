/**
 * Données d'exemple pour présenter les tableaux de bord sans backend rempli
 * (soutenance, capture d'écran, premier lancement). Elles ont exactement la forme
 * des réponses de l'API : les tableaux de bord ne savent pas faire la différence.
 * Le générateur est déterministe : mêmes graphiques à chaque affichage.
 */

function generateur(graine) {
  let a = graine >>> 0;

  return () => {
    a = (a + 0x6d2b79f5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);

    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

const PRODUITS = [
  { nom: 'Tomate', prix: 4.8 },
  { nom: 'Pomme de terre', prix: 3.2 },
  { nom: 'Carotte', prix: 2.4 },
  { nom: 'Orange', prix: 3.6 },
  { nom: 'Banane', prix: 8 },
  { nom: 'Poivron', prix: 7.2 },
  { nom: 'Pomme', prix: 8.8 },
  { nom: 'Raisin', prix: 11 },
  { nom: 'Oignon', prix: 2.8 },
  { nom: 'Concombre', prix: 3.2 },
  { nom: 'Aubergine', prix: 4.5 },
  { nom: 'Citron', prix: 5 },
];

const MARCHES = [
  { id: '1', nom: 'Marché de gros de Fès', ville: 'Fès' },
  { id: '2', nom: 'Marché central de Meknès', ville: 'Meknès' },
  { id: '3', nom: 'Souk Al Wifaq', ville: 'Sefrou' },
  { id: '4', nom: 'Marché des primeurs de Taza', ville: 'Taza' },
];

const JOUR = 86_400_000;

function choisir(rng, liste) {
  return liste[Math.floor(rng() * liste.length)];
}

function pondere(rng, poids) {
  const total = poids.reduce((s, [, p]) => s + p, 0);
  let seuil = rng() * total;

  for (const [valeur, p] of poids) {
    seuil -= p;
    if (seuil <= 0) {
      return valeur;
    }
  }

  return poids[0][0];
}

const arrondi = (n, d = 2) => Number(n.toFixed(d));

/** Âge en jours d'un élément : plus de commandes récentes (croissance de la plateforme). */
function ageAleatoire(rng, jours) {
  return Math.floor(jours * (1 - Math.sqrt(rng())));
}

function creerCommandes({ graine, nombre, jours = 365, fournisseurs, marches, marchands }) {
  const rng = generateur(graine);
  const maintenant = Date.now();

  return Array.from({ length: nombre }, (_, i) => {
    const age = ageAleatoire(rng, jours) + rng() * 0.9;
    const date = new Date(maintenant - age * JOUR);
    const recente = age < 6;
    const statut = recente
      ? pondere(rng, [['en_attente', 20], ['acceptee', 12], ['en_preparation', 14], ['en_livraison', 12], ['prete_a_recuperer', 6], ['livree', 14], ['receptionnee', 18], ['refusee', 4]])
      : pondere(rng, [['receptionnee', 70], ['refusee', 7], ['litige', 6], ['annulee', 7], ['livree', 5]]);

    const nbLignes = 1 + Math.floor(rng() * 3);
    const lignes = Array.from({ length: nbLignes }, (__, j) => {
      const produit = choisir(rng, PRODUITS);
      const quantite = Math.round((60 + rng() * 420) * 10) / 10;
      const prix = arrondi(produit.prix * (0.88 + rng() * 0.26));

      return {
        id: `${i}-${j}`,
        produit_nom: produit.nom,
        quantite_kg: quantite.toFixed(3),
        prix_kg: prix.toFixed(2),
        quantite_recue_kg: ['receptionnee', 'litige'].includes(statut) ? (quantite * (statut === 'litige' ? 0.93 : 1)).toFixed(3) : null,
      };
    });

    const total = lignes.reduce((s, l) => s + Number(l.quantite_kg) * Number(l.prix_kg), 0);
    const valorisee = !['en_attente', 'refusee', 'annulee'].includes(statut);
    const paiement = !valorisee
      ? 'non_paye'
      : statut === 'receptionnee'
        ? pondere(rng, [['paye', 68], ['partiel', 17], ['non_paye', 15]])
        : 'non_paye';
    const paye = paiement === 'paye' ? total : paiement === 'partiel' ? total * (0.3 + rng() * 0.4) : 0;

    return {
      id: String(1000 + i),
      marchand_id: choisir(rng, marchands),
      fournisseur_id: choisir(rng, fournisseurs),
      marche_id: choisir(rng, marches),
      mode_livraison: rng() > 0.35 ? 'livraison' : 'retrait',
      statut,
      statut_paiement: paiement,
      montant_total: total.toFixed(2),
      montant_paye: paye.toFixed(2),
      created_at: date.toISOString(),
      lignes,
    };
  }).sort((a, b) => new Date(b.created_at) - new Date(a.created_at));
}

function creerReclamations(commandes, graine) {
  const rng = generateur(graine);

  return commandes
    .filter((c) => ['litige', 'receptionnee'].includes(c.statut) && rng() < (c.statut === 'litige' ? 0.95 : 0.06))
    .map((c, i) => {
      const attendu = c.lignes.reduce((s, l) => s + Number(l.quantite_kg), 0);
      const ecart = arrondi(2.4 + rng() * 9, 1);
      const statut = pondere(rng, [['ouverte', 25], ['contestee', 20], ['validee', 40], ['rejetee', 15]]);

      return {
        id: String(500 + i),
        commande_id: c.id,
        fournisseur_id: c.fournisseur_id,
        marche_id: c.marche_id,
        motif: pondere(rng, [['poids_manquant', 62], ['qualite', 28], ['autre', 10]]),
        poids_attendu_kg: attendu.toFixed(3),
        poids_recu_kg: (attendu * (1 - ecart / 100)).toFixed(3),
        ecart_pct: ecart.toFixed(2),
        statut,
        created_at: c.created_at,
      };
    });
}

export function demoFournisseur() {
  const commandes = creerCommandes({ graine: 11, nombre: 150, fournisseurs: ['1'], marches: ['1', '2', '3'], marchands: ['21', '22', '23', '24', '25', '26', '27'] });
  const offres = PRODUITS.slice(0, 9).map((p, i) => ({
    id: String(300 + i),
    fournisseur_id: '1',
    produit_id: String(i + 1),
    quantite_disponible_kg: String(300 + ((i * 377) % 2400)),
    quantite_min_kg: String(40 + i * 10),
    prix_kg: p.prix.toFixed(2),
    qualite: ['extra', 'premiere', 'premiere', 'deuxieme', 'extra', 'premiere', 'deuxieme', 'premiere', 'extra'][i],
    statut: i === 7 ? 'masquee' : i === 8 ? 'epuisee' : 'active',
    produit: { id: String(i + 1), nom: p.nom, categorie: i % 4 === 3 ? 'fruit' : 'legume' },
  }));

  return {
    commandes,
    offres,
    reclamations: creerReclamations(commandes, 12),
    strikes: [
      { marche_id: '1', strikes_actifs: 2, seuil_alerte_strikes: 3, seuil_suspension_strikes: 5 },
      { marche_id: '2', strikes_actifs: 3, seuil_alerte_strikes: 3, seuil_suspension_strikes: 5 },
      { marche_id: '3', strikes_actifs: 0, seuil_alerte_strikes: 3, seuil_suspension_strikes: 5 },
    ],
  };
}

export function demoAdmin() {
  const rng = generateur(31);
  const maintenant = Date.now();
  const fournisseursIds = Array.from({ length: 14 }, (_, i) => String(i + 1));
  const commandes = creerCommandes({
    graine: 32,
    nombre: 520,
    fournisseurs: fournisseursIds,
    marches: MARCHES.map((m) => m.id),
    marchands: Array.from({ length: 40 }, (_, i) => String(100 + i)),
  });

  const roles = [
    ...Array(86).fill('marchand'),
    ...Array(26).fill('fournisseur'),
    ...MARCHES.map(() => 'responsable'),
    'admin',
  ];
  const utilisateurs = roles.map((role, i) => ({
    id: String(i + 1),
    role,
    statut: rng() < 0.05 ? 'suspendu' : 'actif',
    cree_le: new Date(maintenant - ageAleatoire(rng, 360) * JOUR).toISOString(),
    marche_id: role === 'marchand' || role === 'responsable' ? choisir(rng, MARCHES).id : null,
  }));

  const villes = ['Fès', 'Meknès', 'Sefrou', 'Berkane', 'Agadir', 'Taroudant', 'Kénitra'];
  const types = ['ferme', 'cultivateur', 'cooperative', 'autre'];
  const fournisseur = (i, statut) => ({
    id: String(i),
    type: pondere(rng, [['ferme', 38], ['cultivateur', 28], ['cooperative', 26], ['autre', 8]]),
    ville: choisir(rng, villes),
    statut_validation: statut,
    cree_le: new Date(maintenant - ageAleatoire(rng, 300) * JOUR).toISOString(),
    utilisateur: { nom: `Fournisseur ${i}`, prenom: '' },
  });
  void types;

  const fournisseurs = {
    en_attente: Array.from({ length: 5 }, (_, i) => fournisseur(100 + i, 'en_attente')),
    valide: Array.from({ length: 18 }, (_, i) => fournisseur(i + 1, 'valide')),
    refuse: Array.from({ length: 3 }, (_, i) => fournisseur(200 + i, 'refuse')),
  };

  const marches = MARCHES.map((m, i) => ({ ...m, statut: i === 3 ? 'inactif' : 'actif', tolerance_poids_pct: '2.00' }));
  const abonnements = marches.flatMap((m, i) => {
    const debut = new Date(maintenant - (120 + i * 40) * JOUR);
    const fin = new Date(debut.getTime() + 365 * JOUR);
    const expire = fin.getTime() < maintenant;

    return [{
      id: String(i + 1),
      marche_id: m.id,
      montant: String([12000, 9500, 7800, 6000][i]),
      date_debut: debut.toISOString().slice(0, 10),
      date_fin: fin.toISOString().slice(0, 10),
      statut: expire ? 'expire' : 'actif',
    }];
  });

  return { marches, utilisateurs, fournisseurs, abonnements, commandes };
}

export function demoResponsable() {
  const rng = generateur(51);
  const maintenant = new Date();
  const fournisseurs = ['1', '2', '3', '4', '5', '6'];
  const commandes = creerCommandes({ graine: 52, nombre: 230, fournisseurs, marches: ['1'], marchands: Array.from({ length: 20 }, (_, i) => String(200 + i)) });

  const boutiques = Array.from({ length: 26 }, (_, i) => ({
    id: String(i + 1),
    marche_id: '1',
    numero: `B-${String(i + 1).padStart(2, '0')}`,
    nom_commerce: `Boutique ${i + 1}`,
    marchand_id: i < 21 ? String(200 + (i % 20)) : null,
    loyer_mensuel: String(1200 + (i % 5) * 150),
    statut: i < 21 ? 'occupee' : 'libre',
  }));

  const loyers = [];
  for (let m = 5; m >= 0; m -= 1) {
    const mois = new Date(maintenant.getFullYear(), maintenant.getMonth() - m, 1);

    for (const b of boutiques.filter((x) => x.statut === 'occupee')) {
      const statut = m === 0
        ? pondere(rng, [['paye', 58], ['a_payer', 30], ['en_retard', 12]])
        : pondere(rng, [['paye', 86], ['en_retard', 14]]);

      loyers.push({
        id: `${m}-${b.id}`,
        boutique_id: b.id,
        mois: mois.toISOString().slice(0, 10),
        montant: b.loyer_mensuel,
        statut,
        boutique: b,
      });
    }
  }

  const reclamations = creerReclamations(commandes, 53);
  const etats = fournisseurs.map((id, i) => ({
    fournisseur_id: id,
    marche_id: '1',
    strikes_actifs: [0, 1, 4, 2, 5, 0][i],
    seuil_alerte_strikes: 3,
    seuil_suspension_strikes: 5,
    alerte: [0, 1, 4, 2, 5, 0][i] >= 3,
    suspension_possible: [0, 1, 4, 2, 5, 0][i] >= 5,
    suspension_en_cours: false,
  }));

  return {
    marche: { id: '1', nom: 'Marché de gros de Fès', tolerance_poids_pct: '2.00', seuil_alerte_strikes: 3, seuil_suspension_strikes: 5 },
    boutiques,
    loyers,
    commandes,
    reclamations,
    etats,
  };
}

export function demoMarchand() {
  const rng = generateur(71);
  const maintenant = Date.now();
  const commandes = creerCommandes({ graine: 72, nombre: 40, jours: 180, fournisseurs: ['1', '2', '3', '4'], marches: ['1'], marchands: ['21'] });

  const stocks = PRODUITS.slice(0, 8).map((p, i) => {
    const seuil = 20 + (i % 3) * 10;
    const quantite = i === 2 || i === 6 ? seuil * 0.6 : seuil * (1.5 + rng() * 5);

    return {
      id: String(i + 1),
      produit_nom: p.nom,
      quantite_kg: quantite.toFixed(3),
      prix_vente_kg: (p.prix * 1.35).toFixed(2),
      seuil_alerte_kg: seuil.toFixed(3),
      sous_seuil: quantite < seuil,
    };
  });

  const ventes = Array.from({ length: 330 }, (_, i) => {
    const date = new Date(maintenant - ageAleatoire(rng, 180) * JOUR - rng() * 36e5 * 9);
    const lignes = Array.from({ length: 1 + Math.floor(rng() * 3) }, (__, j) => {
      const stock = choisir(rng, stocks);
      const quantite = arrondi(2 + rng() * 26, 3);

      return {
        id: `${i}-${j}`,
        quantite_kg: quantite.toFixed(3),
        prix_kg: stock.prix_vente_kg,
        montant_ligne: (quantite * Number(stock.prix_vente_kg)).toFixed(2),
        stock,
      };
    });

    return {
      id: String(i + 1),
      statut: rng() < 0.04 ? 'annulee' : 'confirmee',
      total: lignes.reduce((s, l) => s + Number(l.montant_ligne), 0).toFixed(2),
      created_at: date.toISOString(),
      confirmee_le: date.toISOString(),
      lignes,
    };
  }).sort((a, b) => new Date(b.created_at) - new Date(a.created_at));

  const loyers = Array.from({ length: 6 }, (_, m) => {
    const mois = new Date(new Date().getFullYear(), new Date().getMonth() - m, 1);

    return {
      id: String(m + 1),
      mois: mois.toISOString().slice(0, 10),
      montant: '1350',
      statut: m === 0 ? 'a_payer' : m === 3 ? 'en_retard' : 'paye',
    };
  });

  const offres = PRODUITS.slice(0, 8).map((p, i) => ({
    id: String(300 + i),
    fournisseur_id: String((i % 4) + 1),
    produit_id: String(i + 1),
    quantite_disponible_kg: String(500 + i * 130),
    quantite_min_kg: String(50),
    prix_kg: p.prix.toFixed(2),
    qualite: ['premiere', 'extra', 'deuxieme', 'extra', 'premiere', 'extra', 'deuxieme', 'premiere'][i],
    statut: 'active',
    produit: { id: String(i + 1), nom: p.nom },
  }));

  return { commandes, stocks, ventes, loyers, offres };
}
