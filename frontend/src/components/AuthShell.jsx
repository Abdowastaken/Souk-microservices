import { Link } from 'react-router-dom';
import { TEXTES_AUTH } from '../i18n/textes';
import { Cutout } from './Cutout';
import { Logo } from './Logo';

/** Écrans de connexion / inscription : panneau visuel (zellige, fruits) + formulaire. */
export function AuthShell({ children, large = false }) {
  return (
    <div className="grid min-h-screen lg:grid-cols-[1fr_1.15fr]">
      <aside className="motif-zellige-clair relative hidden overflow-hidden bg-souk-800 p-10 lg:flex lg:flex-col">
        <div aria-hidden="true" className="absolute -right-32 -top-32 h-[28rem] w-[28rem] rounded-full bg-souk-600/40" />
        <div aria-hidden="true" className="absolute -bottom-40 -left-24 h-[30rem] w-[30rem] rounded-full bg-agrume-500/15" />
        <Link to="/" className="relative z-10 self-start"><Logo clair /></Link>
        <div className="relative z-10 mt-14 max-w-md">
          <h2 className="font-display text-4xl font-semibold leading-tight text-white">{TEXTES_AUTH.panneauTitre}</h2>
          <p className="mt-4 text-souk-100">{TEXTES_AUTH.panneauTexte}</p>
        </div>
        <div className="relative z-10 mt-auto h-[22rem]" aria-hidden="true">
          <Cutout nom="ananas" className="flotte absolute bottom-6 left-[2%] h-[62%]" />
          <Cutout nom="tomates" className="absolute bottom-0 left-[22%] z-10 w-[46%]" />
          <Cutout nom="orange" className="flotte absolute bottom-2 right-[6%] z-20 w-[26%] [animation-delay:1s]" />
          <Cutout nom="poivrons" className="absolute bottom-[34%] right-[8%] w-[34%]" />
          <Cutout nom="raisin" className="absolute bottom-[38%] left-[30%] h-[48%]" />
        </div>
      </aside>

      <main id="contenu" className="motif-zellige flex items-start justify-center px-4 py-10 sm:px-8 lg:items-center">
        <div className={`w-full animate-monter ${large ? 'max-w-2xl' : 'max-w-md'}`}>
          <Link to="/" className="mb-6 inline-block lg:hidden"><Logo /></Link>
          {children}
        </div>
      </main>
    </div>
  );
}
