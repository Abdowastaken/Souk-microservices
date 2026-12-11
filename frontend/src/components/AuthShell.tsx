import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { Cutout } from './Cutout';
import { Logo } from './Logo';

/** Mise en page des écrans de connexion / inscription : panneau visuel + formulaire. */
export function AuthShell({ children, large = false }: { children: ReactNode; large?: boolean }) {
  return (
    <div className="grid min-h-screen lg:grid-cols-[1fr_1.1fr]">
      <aside className="relative hidden overflow-hidden bg-gradient-to-br from-souk-200 via-souk-100 to-terre-100 p-10 lg:flex lg:flex-col">
        <div className="absolute -right-32 -top-32 h-[28rem] w-[28rem] rounded-full bg-white/50" />
        <div className="absolute -bottom-40 -left-24 h-[30rem] w-[30rem] rounded-full bg-souk-300/40" />
        <Link to="/" className="relative z-10"><Logo /></Link>
        <div className="relative z-10 mt-14 max-w-md">
          <h2 className="font-display text-4xl font-bold leading-tight text-souk-900">
            Du champ à l’étal, sans intermédiaire.
          </h2>
          <p className="mt-4 text-souk-800/80">
            Commandez en gros auprès des fournisseurs, vendez au détail et suivez votre stock en temps réel.
          </p>
        </div>
        <div className="relative z-10 mt-auto h-[24rem]" aria-hidden="true">
          <Cutout nom="ananas" className="absolute bottom-6 left-[2%] h-[62%] flotte" />
          <Cutout nom="tomates" className="absolute bottom-0 left-[22%] z-10 w-[46%]" />
          <Cutout nom="orange" className="absolute bottom-2 right-[6%] z-20 w-[26%] flotte" style={{ animationDelay: '1s' }} />
          <Cutout nom="poivrons" className="absolute bottom-[34%] right-[8%] w-[34%]" />
          <Cutout nom="raisin" className="absolute bottom-[38%] left-[30%] h-[48%]" />
        </div>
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
