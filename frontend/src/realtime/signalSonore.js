/**
 * Bip WebAudio pour les alertes importantes (offre de course, livreur proche).
 * Les navigateurs n'autorisent le son qu'après une interaction : le contexte
 * audio est créé au premier clic ou à la première touche. La préférence est
 * gardée dans le navigateur (localStorage).
 */

const CLE_PREFERENCE = 'souk.son';
let contexte = null;

function deverrouiller() {
  if (contexte) {
    return;
  }

  const Classe = window.AudioContext ?? window.webkitAudioContext;

  if (Classe) {
    contexte = new Classe();
  }
}

if (typeof window !== 'undefined') {
  window.addEventListener('pointerdown', deverrouiller, { once: true, capture: true });
  window.addEventListener('keydown', deverrouiller, { once: true, capture: true });
}

export function sonActive() {
  try {
    return window.localStorage.getItem(CLE_PREFERENCE) !== 'non';
  } catch {
    return true;
  }
}

export function activerSon(actif) {
  try {
    window.localStorage.setItem(CLE_PREFERENCE, actif ? 'oui' : 'non');
  } catch {
    // Stockage indisponible (navigation privée) : préférence non mémorisée.
  }
}

/** Deux notes brèves ; sans effet si le son est coupé ou pas encore autorisé. */
export function bip() {
  if (!contexte || !sonActive()) {
    return;
  }

  try {
    if (contexte.state === 'suspended') {
      void contexte.resume();
    }

    const debut = contexte.currentTime;

    [880, 1175].forEach((frequence, index) => {
      const oscillateur = contexte.createOscillator();
      const volume = contexte.createGain();
      const t = debut + index * 0.18;

      oscillateur.type = 'sine';
      oscillateur.frequency.value = frequence;
      volume.gain.setValueAtTime(0.0001, t);
      volume.gain.exponentialRampToValueAtTime(0.25, t + 0.02);
      volume.gain.exponentialRampToValueAtTime(0.0001, t + 0.16);
      oscillateur.connect(volume).connect(contexte.destination);
      oscillateur.start(t);
      oscillateur.stop(t + 0.17);
    });
  } catch {
    // Audio indisponible : l'alerte visuelle suffit.
  }
}
