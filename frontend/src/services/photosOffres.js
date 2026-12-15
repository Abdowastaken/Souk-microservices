/**
 * Photos des offres, conservées dans le localStorage du navigateur.
 *
 * Le backend ne gère pas encore les fichiers : tant que ce sera le cas, les photos
 * téléversées par un fournisseur sont visibles dans CE navigateur (donc par le
 * marchand qui consulte le catalogue depuis la même machine, ce qui suffit pour la
 * démonstration). Pour passer en production, il suffira de remplacer les quatre
 * fonctions exportées ci-dessous par des appels à l'API : les composants ne changent pas.
 *
 * Clé de stockage : souk.photos.offre.<id>  →  JSON : tableau de data-URL JPEG.
 */

const PREFIXE = 'souk.photos.offre.';
export const EVENEMENT_PHOTOS = 'souk:photos';
export const MAX_PHOTOS_PAR_OFFRE = 4;
const TAILLE_MAX_FICHIER = 10 * 1024 * 1024;

const cle = (offreId) => `${PREFIXE}${offreId}`;

export function lireBrut(offreId) {
  try {
    return localStorage.getItem(cle(offreId));
  } catch {
    return null;
  }
}

export function analyserPhotos(brut) {
  if (!brut) {
    return [];
  }

  try {
    const valeur = JSON.parse(brut);

    return Array.isArray(valeur)
      ? valeur.filter((x) => typeof x === 'string' && x.startsWith('data:image/'))
      : [];
  } catch {
    return [];
  }
}

export function lirePhotos(offreId) {
  return analyserPhotos(lireBrut(offreId));
}

function notifier(offreId) {
  window.dispatchEvent(new CustomEvent(EVENEMENT_PHOTOS, { detail: { offreId } }));
}

/** Enregistre la liste complète. Renvoie { ok: true } ou { ok: false, erreur }. */
export function ecrirePhotos(offreId, photos) {
  try {
    if (!photos || photos.length === 0) {
      localStorage.removeItem(cle(offreId));
    } else {
      localStorage.setItem(cle(offreId), JSON.stringify(photos.slice(0, MAX_PHOTOS_PAR_OFFRE)));
    }

    notifier(offreId);

    return { ok: true };
  } catch (erreur) {
    const plein = erreur instanceof DOMException && (erreur.name === 'QuotaExceededError' || erreur.code === 22);

    return {
      ok: false,
      erreur: plein
        ? 'Espace de stockage du navigateur saturé : retirez des photos d’anciennes offres.'
        : 'Impossible d’enregistrer les photos dans ce navigateur.',
    };
  }
}

export function supprimerPhotos(offreId) {
  return ecrirePhotos(offreId, []);
}

/** Octets approximatifs occupés par toutes les photos d'offres. */
export function usagePhotos() {
  let total = 0;

  try {
    for (let i = 0; i < localStorage.length; i += 1) {
      const nom = localStorage.key(i);

      if (nom?.startsWith(PREFIXE)) {
        total += (localStorage.getItem(nom)?.length ?? 0) * 2;
      }
    }
  } catch {
    return 0;
  }

  return total;
}

function chargerImage(fichier) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(fichier);
    const image = new Image();

    image.onload = () => {
      URL.revokeObjectURL(url);
      resolve(image);
    };
    image.onerror = () => {
      URL.revokeObjectURL(url);
      reject(new Error(`« ${fichier.name} » n’est pas une image lisible.`));
    };
    image.src = url;
  });
}

/**
 * Redimensionne (côté long ≤ `cote`) et recompresse en JPEG pour tenir
 * dans les ~5 Mo du localStorage : une photo de téléphone de 4 Mo devient ~90 Ko.
 */
export async function compresserImage(fichier, { cote = 900, qualite = 0.78 } = {}) {
  if (!fichier.type.startsWith('image/')) {
    throw new Error(`« ${fichier.name} » n’est pas une image.`);
  }

  if (fichier.size > TAILLE_MAX_FICHIER) {
    throw new Error(`« ${fichier.name} » dépasse 10 Mo.`);
  }

  const image = await chargerImage(fichier);
  const echelle = Math.min(1, cote / Math.max(image.naturalWidth, image.naturalHeight));
  const largeur = Math.max(1, Math.round(image.naturalWidth * echelle));
  const hauteur = Math.max(1, Math.round(image.naturalHeight * echelle));

  const toile = document.createElement('canvas');
  toile.width = largeur;
  toile.height = hauteur;

  const contexte = toile.getContext('2d');
  contexte.fillStyle = '#ffffff';
  contexte.fillRect(0, 0, largeur, hauteur);
  contexte.drawImage(image, 0, 0, largeur, hauteur);

  return toile.toDataURL('image/jpeg', qualite);
}
