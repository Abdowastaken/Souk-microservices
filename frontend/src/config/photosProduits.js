/**
 * Photos réelles des produits (public/catalogue/<slug>-<n>.jpg), issues de jeux de
 * données ouverts (voir public/catalogue/LISEZMOI.txt). Elles servent d'illustration
 * quand le fournisseur n'a pas téléversé ses propres photos.
 */
const NOMBRE_PHOTOS = {
  tomate: 2, 'pomme-de-terre': 2, carotte: 2, pomme: 2, banane: 2, orange: 2,
  poivron: 2, brocoli: 2, raisin: 2, ananas: 2, grenade: 1, 'chou-fleur': 2,
  poire: 2, concombre: 1, laitue: 2, gingembre: 2, mangue: 1, kiwi: 1,
  aubergine: 2, ail: 2, mais: 2, oignon: 1, citron: 2, piment: 2, chou: 1,
};

/** Ordre important : les noms composés passent avant leur premier mot. */
const MOTIFS = [
  [/\bpommes? de terre\b/, 'pomme-de-terre'],
  [/\bchou[ -]?fleurs?\b/, 'chou-fleur'],
  [/\btomates?\b/, 'tomate'],
  [/\bcarottes?\b/, 'carotte'],
  [/\bpommes?\b/, 'pomme'],
  [/\bbananes?\b/, 'banane'],
  [/\boranges?\b|\bclementines?\b|\bmandarines?\b/, 'orange'],
  [/\bpoivrons?\b/, 'poivron'],
  [/\bbrocolis?\b/, 'brocoli'],
  [/\braisins?\b/, 'raisin'],
  [/\bananas\b/, 'ananas'],
  [/\bgrenades?\b/, 'grenade'],
  [/\bpoires?\b/, 'poire'],
  [/\bconcombres?\b/, 'concombre'],
  [/\blaitues?\b|\bsalades?\b/, 'laitue'],
  [/\bgingembres?\b/, 'gingembre'],
  [/\bmangues?\b/, 'mangue'],
  [/\bkiwis?\b/, 'kiwi'],
  [/\baubergines?\b/, 'aubergine'],
  [/\bail\b/, 'ail'],
  [/\bmais\b/, 'mais'],
  [/\boignons?\b/, 'oignon'],
  [/\bcitrons?\b/, 'citron'],
  [/\bpiments?\b/, 'piment'],
  [/\bchoux?\b/, 'chou'],
];

function normaliser(texte) {
  return String(texte ?? '')
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[’']/g, ' ');
}

export function slugProduit(nom) {
  const texte = normaliser(nom);
  const trouve = MOTIFS.find(([motif]) => motif.test(texte));

  return trouve ? trouve[1] : null;
}

/** Entier stable à partir d'un identifiant, pour varier la photo d'une offre à l'autre. */
function graine(valeur) {
  const texte = String(valeur ?? '0');
  let h = 0;

  for (let i = 0; i < texte.length; i += 1) {
    h = (h * 31 + texte.charCodeAt(i)) >>> 0;
  }

  return h;
}

/** Toutes les photos réelles connues pour un produit (peut être vide). */
export function photosProduit(nom) {
  const slug = slugProduit(nom);

  if (!slug) {
    return [];
  }

  return Array.from(
    { length: NOMBRE_PHOTOS[slug] },
    (_, i) => `/catalogue/${slug}-${i + 1}.jpg`,
  );
}

/** Une photo de produit, variable selon `cle` (par exemple l'identifiant de l'offre). */
export function photoProduit(nom, cle = 0) {
  const liste = photosProduit(nom);

  return liste.length ? liste[graine(cle) % liste.length] : null;
}
