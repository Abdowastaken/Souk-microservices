import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { Logo } from './Logo';
import { PileDeMarche } from './illustrations/Produce';

/** Mise en page des écrans de connexion / inscription : panneau visuel + formulaire. */
export function AuthShell({ children, large = false }: { children: ReactNode; large?: boolean }) {
  return (
    <div className="grid min-h-screen lg:grid-cols-[1fr_1.1fr]">
      <aside className="relative hidden overflow-hidden bg-souk-800 p-10 text-white lg:flex lg:flex-col">
        <div className="absolute -right-24 -top-24 h-96 w-96 rounded-full bg-souk-700/60" />
        <div className="absolute -bottom-32 -left-20 h-[28rem] w-[28rem] rounded-full bg-souk-900/60" />
        <Link to="/" className="relative z-10"><Logo clair /></Link>
        <div className="relative z-10 mt-14 max-w-md">
          <h2 className="font-display text-4xl font-bold leading-tight">
            Du champ à l’étal, sans intermédiaire.
          </h2>
          <p className="mt-4 text-souk-100">
            Commandez en gros auprès des fournisseurs, vendez au détail et suivez votre stock en temps réel.
          </p>
        </div>
        <PileDeMarche className="relative z-10 mt-auto h-[26rem] w-full" />
      </aside>

      <main className="flex items-center justify-center px-4 py-10 sm:px-8">
        <div className={`monte w-full ${large ? 'max-w-2xl' : 'max-w-md'}`}>
          <Link to="/" className="mb-6 block lg:hidden"><Logo /></Link>
          {children}
        </div>
      </main>
    </div>
  );
}
