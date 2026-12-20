import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { photoProduit, photosProduit } from '../config/photosProduits';
import { usePhotosOffre } from '../hooks/usePhotosOffre';
import { MAX_PHOTOS_PAR_OFFRE, compresserImage } from '../services/photosOffres';
import { classesBoutonSecondaire } from '../styles/ui';

/**
 * Images d'une offre : d'abord les photos du fournisseur (localStorage),
 * à défaut des photos réelles du produit (jeux de données ouverts).
 */
function imagesOffre(offre, photosFournisseur) {
  const nom = offre?.produit?.nom ?? offre?.produit_nom ?? '';

  if (photosFournisseur?.length) {
    return photosFournisseur.map((src) => ({ src, origine: 'fournisseur' }));
  }

  const illustration = photoProduit(nom, offre?.id);

  return illustration ? [{ src: illustration, origine: 'illustration' }] : [];
}

function Repli({ nom, className }) {
  return (
    <div
      className={`flex items-center justify-center bg-gradient-to-br from-souk-100 to-agrume-100 font-display text-4xl font-extrabold text-souk-700 ${className}`}
      aria-label={nom}
    >
      {(nom || '?').slice(0, 1).toUpperCase()}
    </div>
  );
}

/** Vignette carrée ou rectangulaire d'une offre (tableaux, listes). */
export function VignetteOffre({ offre, className = 'h-12 w-12' }) {
  const photos = usePhotosOffre(offre?.id);
  const [premiere] = imagesOffre(offre, photos);
  const nom = offre?.produit?.nom ?? `Produit #${offre?.produit_id ?? ''}`;

  if (!premiere) {
    return <Repli nom={nom} className={`rounded-lg text-lg ${className}`} />;
  }

  return (
    <img
      src={premiere.src}
      alt={nom}
      loading="lazy"
      decoding="async"
      className={`rounded-lg object-cover ring-1 ring-encre-200 ${className}`}
    />
  );
}

/** Visionneuse plein écran : flèches du clavier, Échap, vignettes. */
export function Visionneuse({ images, indexInitial = 0, titre, onFermer }) {
  const [index, setIndex] = useState(indexInitial);
  const boutonFermer = useRef(null);
  const total = images.length;

  useEffect(() => {
    boutonFermer.current?.focus();
    const ancienne = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    function surTouche(evenement) {
      if (evenement.key === 'Escape') {
        onFermer();
      } else if (evenement.key === 'ArrowRight') {
        setIndex((i) => (i + 1) % total);
      } else if (evenement.key === 'ArrowLeft') {
        setIndex((i) => (i - 1 + total) % total);
      }
    }

    window.addEventListener('keydown', surTouche);

    return () => {
      document.body.style.overflow = ancienne;
      window.removeEventListener('keydown', surTouche);
    };
  }, [total, onFermer]);

  if (total === 0) {
    return null;
  }

  const courante = images[index];

  return createPortal(
    <div
      role="dialog"
      aria-modal="true"
      aria-label={`Photos : ${titre}`}
      className="fixed inset-0 z-[100] flex flex-col bg-souk-900/90 p-4 backdrop-blur-sm sm:p-8"
      onClick={onFermer}
    >
      <div className="flex items-center justify-between gap-4 text-white">
        <div>
          <p className="font-display text-xl font-bold">{titre}</p>
          <p className="text-xs text-souk-200">
            {courante.origine === 'fournisseur' ? 'Photo du fournisseur' : 'Photo illustrative du produit'} · {index + 1} / {total}
          </p>
        </div>
        <button
          ref={boutonFermer}
          type="button"
          onClick={onFermer}
          className="rounded-lg border border-white/30 px-3 py-1.5 text-sm font-semibold hover:bg-white/10"
        >
          Fermer
        </button>
      </div>

      <div className="relative mt-4 flex min-h-0 flex-1 items-center justify-center" onClick={(e) => e.stopPropagation()}>
        <img src={courante.src} alt={titre} className="max-h-full max-w-full rounded-2xl object-contain shadow-2xl" />
        {total > 1 ? (
          <>
            <button
              type="button"
              aria-label="Photo précédente"
              onClick={() => setIndex((i) => (i - 1 + total) % total)}
              className="absolute left-0 top-1/2 -translate-y-1/2 rounded-full bg-white/90 px-3.5 py-2 text-lg font-bold text-souk-900 shadow hover:bg-white sm:-left-2"
            >
              ‹
            </button>
            <button
              type="button"
              aria-label="Photo suivante"
              onClick={() => setIndex((i) => (i + 1) % total)}
              className="absolute right-0 top-1/2 -translate-y-1/2 rounded-full bg-white/90 px-3.5 py-2 text-lg font-bold text-souk-900 shadow hover:bg-white sm:-right-2"
            >
              ›
            </button>
          </>
        ) : null}
      </div>

      {total > 1 ? (
        <div className="mt-4 flex justify-center gap-2" onClick={(e) => e.stopPropagation()}>
          {images.map((image, i) => (
            <button
              key={image.src.slice(-40) + i}
              type="button"
              onClick={() => setIndex(i)}
              aria-label={`Voir la photo ${i + 1}`}
              className={`h-14 w-14 overflow-hidden rounded-lg ring-2 transition ${i === index ? 'ring-agrume-400' : 'ring-transparent opacity-70 hover:opacity-100'}`}
            >
              <img src={image.src} alt="" className="h-full w-full object-cover" />
            </button>
          ))}
        </div>
      ) : null}
    </div>,
    document.body,
  );
}

/**
 * Grande photo d'une offre (cartes du catalogue marchand) : survol zoomé,
 * pastille d'origine, compteur de photos, ouverture de la visionneuse au clic.
 */
export function PhotoOffre({ offre, className = '', ratio = 'aspect-[4/3]' }) {
  const photos = usePhotosOffre(offre?.id);
  const images = imagesOffre(offre, photos);
  const [ouverte, setOuverte] = useState(false);
  const nom = offre?.produit?.nom ?? `Produit #${offre?.produit_id ?? ''}`;

  if (images.length === 0) {
    return <Repli nom={nom} className={`${ratio} w-full ${className}`} />;
  }

  const [premiere] = images;

  return (
    <>
      <button
        type="button"
        onClick={() => setOuverte(true)}
        aria-label={`Voir les photos : ${nom}`}
        className={`group/photo relative block w-full overflow-hidden bg-kraft ${ratio} ${className}`}
      >
        <img
          src={premiere.src}
          alt={nom}
          loading="lazy"
          decoding="async"
          className="h-full w-full object-cover transition duration-700 group-hover/photo:scale-110"
        />
        <span className="absolute bottom-2 left-2 rounded-full bg-souk-900/75 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-white backdrop-blur">
          {premiere.origine === 'fournisseur' ? 'Photo du fournisseur' : 'Photo illustrative'}
        </span>
        {images.length > 1 ? (
          <span className="absolute bottom-2 right-2 rounded-full bg-white/90 px-2.5 py-1 text-[10px] font-bold text-souk-900">
            {images.length} photos
          </span>
        ) : null}
      </button>
      {ouverte ? <Visionneuse images={images} titre={nom} onFermer={() => setOuverte(false)} /> : null}
    </>
  );
}

/**
 * Champ de téléversement du fournisseur. Contrôlé : le parent garde `photos`
 * (data-URL) et décide quand les enregistrer (après création de l'offre).
 */
export function ChampPhotosOffre({ photos, onChange, nomProduit }) {
  const entree = useRef(null);
  const [erreur, setErreur] = useState(null);
  const [traitement, setTraitement] = useState(false);
  const [glisse, setGlisse] = useState(false);
  const illustration = photosProduit(nomProduit)[0];

  async function ajouter(fichiers) {
    const liste = Array.from(fichiers ?? []);

    if (liste.length === 0) {
      return;
    }

    setErreur(null);
    const restantes = MAX_PHOTOS_PAR_OFFRE - photos.length;

    if (restantes <= 0) {
      setErreur(`Maximum ${MAX_PHOTOS_PAR_OFFRE} photos par offre.`);
      return;
    }

    setTraitement(true);
    const nouvelles = [];

    for (const fichier of liste.slice(0, restantes)) {
      try {
        nouvelles.push(await compresserImage(fichier));
      } catch (e) {
        setErreur(e instanceof Error ? e.message : 'Photo illisible.');
      }
    }

    if (liste.length > restantes) {
      setErreur(`Seules ${restantes} photo(s) ont été ajoutées (maximum ${MAX_PHOTOS_PAR_OFFRE}).`);
    }

    if (nouvelles.length) {
      onChange([...photos, ...nouvelles]);
    }

    setTraitement(false);

    if (entree.current) {
      entree.current.value = '';
    }
  }

  return (
    <div className="space-y-3">
      <div
        onDragOver={(e) => {
          e.preventDefault();
          setGlisse(true);
        }}
        onDragLeave={() => setGlisse(false)}
        onDrop={(e) => {
          e.preventDefault();
          setGlisse(false);
          void ajouter(e.dataTransfer.files);
        }}
        className={`rounded-xl border-2 border-dashed p-4 transition ${glisse ? 'border-souk-500 bg-souk-50' : 'border-encre-300 bg-kraft/40'}`}
      >
        <div className="flex flex-wrap items-center gap-3">
          <input
            ref={entree}
            id="photos-offre"
            type="file"
            accept="image/*"
            multiple
            className="sr-only"
            onChange={(e) => void ajouter(e.target.files)}
          />
          <label htmlFor="photos-offre" className={`${classesBoutonSecondaire} cursor-pointer`}>
            {traitement ? 'Traitement…' : 'Ajouter des photos'}
          </label>
          <p className="text-xs text-encre-600">
            Glissez-déposez ou choisissez jusqu’à {MAX_PHOTOS_PAR_OFFRE} photos (JPG, PNG, WebP). Elles sont
            redimensionnées puis enregistrées dans ce navigateur.
          </p>
        </div>

        {photos.length > 0 ? (
          <ul className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
            {photos.map((src, i) => (
              <li key={src.slice(-32) + i} className="group relative overflow-hidden rounded-lg ring-1 ring-encre-200">
                <img src={src} alt={`Photo ${i + 1} de l’offre`} className="aspect-square w-full object-cover" />
                {i === 0 ? (
                  <span className="absolute left-1.5 top-1.5 rounded-full bg-agrume-400 px-2 py-0.5 text-[10px] font-bold text-souk-900">
                    Principale
                  </span>
                ) : null}
                <div className="absolute inset-x-0 bottom-0 flex justify-between gap-1 bg-souk-900/70 p-1 opacity-0 transition group-hover:opacity-100 focus-within:opacity-100">
                  {i > 0 ? (
                    <button
                      type="button"
                      onClick={() => onChange([photos[i], ...photos.filter((_, j) => j !== i)])}
                      className="rounded bg-white/90 px-1.5 py-0.5 text-[10px] font-semibold text-souk-900"
                    >
                      Principale
                    </button>
                  ) : <span />}
                  <button
                    type="button"
                    onClick={() => onChange(photos.filter((_, j) => j !== i))}
                    className="rounded bg-tomate-600 px-1.5 py-0.5 text-[10px] font-semibold text-white"
                  >
                    Retirer
                  </button>
                </div>
              </li>
            ))}
          </ul>
        ) : illustration ? (
          <div className="mt-4 flex items-center gap-3 text-xs text-encre-600">
            <img src={illustration} alt="" className="h-14 w-14 rounded-lg object-cover ring-1 ring-encre-200" />
            <p>Sans photo de votre part, le marchand verra une photo illustrative du produit.</p>
          </div>
        ) : null}
      </div>

      {erreur ? <p role="alert" className="text-xs font-medium text-tomate-700">{erreur}</p> : null}
    </div>
  );
}
