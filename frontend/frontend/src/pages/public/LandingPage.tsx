import { Link, Navigate } from 'react-router-dom';
import { Logo } from '../../components/Logo';
import { Chargement } from '../../components/ui';
import { PileDeMarche, Tomate, Brocoli, Orange, Poivron } from '../../components/illustrations/Produce';
import { accueilPourRole } from '../../config/acces';
import { useAuth } from '../../context/AuthContext';

const ROLES = [
  { titre: 'Fournisseur', txt: 'Publiez vos offres, acceptez les commandes, suivez les livraisons.', visuel: <Brocoli className="h-16" /> },
  { titre: 'Marchand', txt: 'Commandez en gros, encaissez au détail, stock mis à jour tout seul.', visuel: <Tomate className="h-16" /> },
  { titre: 'Responsable du marché', txt: 'Boutiques, loyers, réclamations et fiabilité des fournisseurs.', visuel: <Poivron className="h-16" /> },
  { titre: 'Administrateur', txt: 'Marchés, comptes validés, abonnements et suspensions.', visuel: <Orange className="h-16" /> },
];

const ETAPES = [
  ['01', 'Le fournisseur publie', 'Prix au kilo, quantité disponible, minimum de commande.'],
  ['02', 'Le marchand commande', 'Livraison ou retrait, date souhaitée, quantité réservée.'],
  ['03', 'Pesée et contrôle', 'Tolérance de 2 %. Au-delà, réclamation et strike.'],
  ['04', 'Vente au détail', 'Caisse intégrée : 2 kg vendus, 2 kg retirés du stock.'],
];

export function LandingPage() {
  const { utilisateur, chargement } = useAuth();

  if (chargement) {
    return <div className="flex min-h-screen items-center justify-center"><Chargement message="Ouverture de Souk…" /></div>;
  }
  if (utilisateur) {
    return <Navigate to={accueilPourRole(utilisateur.role)} replace />;
  }

  return (
    <div className="overflow-x-hidden">
      <header className="mx-auto flex max-w-7xl items-center justify-between px-4 py-5 sm:px-6">
        <Logo />
        <nav className="hidden gap-8 text-sm font-semibold text-encre-700 md:flex">
          <a href="#roles" className="hover:text-souk-700">Pour qui ?</a>
          <a href="#fonctionnement" className="hover:text-souk-700">Fonctionnement</a>
          <a href="#fiabilite" className="hover:text-souk-700">Fiabilité</a>
        </nav>
        <div className="flex items-center gap-2">
          <Link to="/login" className="px-3 py-2 text-sm font-semibold text-souk-800 hover:underline">Connexion</Link>
          <Link to="/register" className="rounded-lg bg-souk-700 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-souk-800">
            Créer un compte
          </Link>
        </div>
      </header>

      {/* Héros */}
      <section className="relative mx-auto grid max-w-7xl items-center gap-8 px-4 pb-24 pt-8 sm:px-6 lg:grid-cols-2">
        <div className="monte">
          <span className="inline-flex items-center gap-2 rounded-full bg-souk-100 px-3 py-1 text-xs font-bold uppercase tracking-wider text-souk-800">
            <span className="h-2 w-2 rounded-full bg-tomate-500" /> Vente en gros · Maroc
          </span>
          <h1 className="mt-5 text-5xl font-extrabold leading-[1.05] text-souk-900 sm:text-6xl">
            Le souk de gros,
            <br />
            <span className="relative text-tomate-500">
              frais
              <svg viewBox="0 0 200 12" className="absolute -bottom-2 left-0 w-full" aria-hidden="true"><path d="M2 8c40-8 120-8 196 0" stroke="#f2711a" strokeWidth="5" fill="none" strokeLinecap="round" /></svg>
            </span>{' '}
            et connecté.
          </h1>
          <p className="mt-6 max-w-lg text-lg text-encre-600">
            Fournisseurs, marchands et responsables de marché sur une seule plateforme : des centaines de kilos de fruits
            et légumes commandés, pesés, vendus et suivis sans papier.
          </p>
          <div className="mt-8 flex flex-wrap gap-3">
            <Link to="/register" className="rounded-xl bg-souk-700 px-6 py-3 text-sm font-bold text-white shadow-carte transition hover:-translate-y-0.5 hover:bg-souk-800">
              Commencer gratuitement
            </Link>
            <Link to="/login" className="rounded-xl border-2 border-souk-700 px-6 py-3 text-sm font-bold text-souk-800 transition hover:bg-souk-100">
              J’ai déjà un compte
            </Link>
          </div>
          <dl className="mt-10 grid max-w-md grid-cols-3 gap-4 text-center">
            {[['4', 'espaces par rôle'], ['2 %', 'tolérance de pesée'], ['0', 'papier']].map(([n, l]) => (
              <div key={l} className="rounded-xl bg-white/80 p-3 shadow-sm">
                <dt className="font-display text-2xl font-extrabold text-souk-800">{n}</dt>
                <dd className="text-xs text-encre-500">{l}</dd>
              </div>
            ))}
          </dl>
        </div>

        <div className="relative">
          <div className="absolute inset-4 rounded-[3rem] bg-gradient-to-br from-souk-200 via-souk-100 to-terre-100" />
          <PileDeMarche className="relative h-[28rem] w-full sm:h-[34rem]" />
          <div className="absolute bottom-2 left-0 rounded-xl bg-white p-3 shadow-carte sm:-left-4">
            <p className="text-[11px] font-semibold uppercase text-encre-500">Tomates · offre du jour</p>
            <p className="font-display text-xl font-extrabold text-souk-800">4,80 DH <span className="text-xs font-medium text-encre-500">/ kg</span></p>
          </div>
        </div>
      </section>

      {/* Rôles */}
      <section id="roles" className="bg-souk-800 py-20 text-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6">
          <h2 className="max-w-xl text-4xl font-bold">Un espace pensé pour chaque acteur du marché.</h2>
          <div className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            {ROLES.map((r) => (
              <article key={r.titre} className="rounded-2xl bg-souk-700/60 p-6 ring-1 ring-white/10 transition hover:-translate-y-1 hover:bg-souk-700">
                {r.visuel}
                <h3 className="mt-4 text-lg font-bold">{r.titre}</h3>
                <p className="mt-2 text-sm text-souk-100">{r.txt}</p>
              </article>
            ))}
          </div>
        </div>
      </section>

      {/* Fonctionnement */}
      <section id="fonctionnement" className="mx-auto max-w-7xl px-4 py-20 sm:px-6">
        <h2 className="text-4xl font-bold text-souk-900">De l’offre à la caisse, en quatre temps.</h2>
        <ol className="mt-10 grid gap-5 md:grid-cols-4">
          {ETAPES.map(([n, t, d]) => (
            <li key={n} className="rounded-2xl border border-encre-200 bg-white p-6 shadow-sm">
              <span className="font-display text-4xl font-extrabold text-terre-400">{n}</span>
              <h3 className="mt-3 font-bold text-souk-900">{t}</h3>
              <p className="mt-1 text-sm text-encre-600">{d}</p>
            </li>
          ))}
        </ol>
      </section>

      {/* Fiabilité */}
      <section id="fiabilite" className="mx-auto max-w-7xl px-4 pb-20 sm:px-6">
        <div className="grid items-center gap-8 rounded-3xl bg-kraft p-8 md:grid-cols-2 md:p-12">
          <div>
            <h2 className="text-3xl font-bold text-souk-900">Un poids juste, des fournisseurs fiables.</h2>
            <p className="mt-3 text-encre-600">
              Chaque commande est pesée à la réception. Un manque au-delà de la tolérance déclenche un strike, vérifié par le
              responsable du marché. Alerte à 3, suspension possible à 5, expiration après 6 mois.
            </p>
          </div>
          <div className="flex items-end justify-center gap-3" aria-label="Exemple de strikes">
            {[1, 2, 3, 4, 5].map((i) => (
              <div key={i} className={`w-12 rounded-t-xl ${i < 3 ? 'bg-souk-400' : i < 5 ? 'bg-terre-400' : 'bg-tomate-500'}`} style={{ height: `${40 + i * 24}px` }} />
            ))}
          </div>
        </div>
      </section>

      <footer className="border-t border-encre-200 bg-white/70 py-8 text-center text-sm text-encre-500">
        <Logo /> <p className="mt-2">Plateforme de vente en gros de fruits et légumes — projet académique.</p>
      </footer>
    </div>
  );
}
