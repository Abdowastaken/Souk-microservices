import { useState } from 'react';
import { Link, Navigate } from 'react-router-dom';
import { Cutout } from '../../components/Cutout';
import { Logo } from '../../components/Logo';
import { Chargement } from '../../components/ui';
import { accueilPourRole } from '../../config/acces';
import { useAuth } from '../../context/AuthContext';

type Categorie = 'Fruits' | 'Légumes' | 'Agrumes';

interface Produit {
  slug: string;
  nom: string;
  cat: Categorie;
  prix: string;
  min: string;
  dispo: string;
  origine: string;
  badge?: string;
}

/** Exemples d'offres (illustratif) : les vraies offres viennent du service catalogue. */
const PRODUITS: Produit[] = [
  { slug: 'tomates', nom: 'Tomates grappe', cat: 'Légumes', prix: '4,80', min: '100 kg', dispo: '2 400 kg', origine: 'Berkane', badge: 'Nouveau' },
  { slug: 'orange', nom: 'Orange Maroc Late', cat: 'Agrumes', prix: '3,60', min: '200 kg', dispo: '5 000 kg', origine: 'Agadir', badge: 'Populaire' },
  { slug: 'poivrons', nom: 'Poivrons tricolores', cat: 'Légumes', prix: '7,20', min: '80 kg', dispo: '900 kg', origine: 'Taroudant' },
  { slug: 'raisin', nom: 'Raisin blanc', cat: 'Fruits', prix: '11,00', min: '50 kg', dispo: '600 kg', origine: 'Boulemane' },
  { slug: 'ananas', nom: 'Ananas', cat: 'Fruits', prix: '9,50', min: '60 kg', dispo: '450 kg', origine: 'Import' },
  { slug: 'carottes', nom: 'Carottes', cat: 'Légumes', prix: '2,40', min: '150 kg', dispo: '3 800 kg', origine: 'Meknès' },
  { slug: 'banane', nom: 'Bananes', cat: 'Fruits', prix: '8,00', min: '100 kg', dispo: '1 100 kg', origine: 'Agadir' },
  { slug: 'brocoli', nom: 'Brocolis', cat: 'Légumes', prix: '6,00', min: '60 kg', dispo: '700 kg', origine: 'Saïs' },
  { slug: 'grenade', nom: 'Grenades', cat: 'Fruits', prix: '10,50', min: '80 kg', dispo: '800 kg', origine: 'Tadla' },
  { slug: 'chou-fleur', nom: 'Chou-fleur', cat: 'Légumes', prix: '3,90', min: '100 kg', dispo: '1 500 kg', origine: 'Fès' },
  { slug: 'poire', nom: 'Poires', cat: 'Fruits', prix: '8,80', min: '60 kg', dispo: '520 kg', origine: 'Sefrou' },
  { slug: 'concombre', nom: 'Concombres', cat: 'Légumes', prix: '3,20', min: '100 kg', dispo: '1 800 kg', origine: 'Souss' },
];

const FILTRES: Array<'Tout' | Categorie> = ['Tout', 'Fruits', 'Légumes', 'Agrumes'];

const ACTEURS = [
  { nom: 'Fournisseur', img: 'raisin', txt: 'Publiez vos offres, acceptez les commandes, suivez chaque livraison.' },
  { nom: 'Marchand', img: 'orange', txt: 'Commandez en gros, encaissez au détail, stock mis à jour automatiquement.' },
  { nom: 'Responsable de marché', img: 'poivrons', txt: 'Boutiques, loyers, réclamations et fiabilité des fournisseurs.' },
  { nom: 'Administrateur', img: 'ananas', txt: 'Marchés, validation des comptes, abonnements et suspensions.' },
];

const ETAPES = [
  ['01', 'Offre publiée', 'Prix au kilo, quantité disponible, minimum de commande.'],
  ['02', 'Commande', 'Livraison ou retrait, date souhaitée, quantité réservée.'],
  ['03', 'Pesée', 'Contrôle à la réception, tolérance de 2 %.'],
  ['04', 'Caisse', 'Vente au détail : 2 kg vendus, 2 kg retirés du stock.'],
];

export function LandingPage() {
  const { utilisateur, chargement } = useAuth();
  const [filtre, setFiltre] = useState<'Tout' | Categorie>('Tout');

  if (chargement) {
    return <div className="flex min-h-screen items-center justify-center"><Chargement message="Ouverture de Souk…" /></div>;
  }
  if (utilisateur) {
    return <Navigate to={accueilPourRole(utilisateur.role)} replace />;
  }

  const visibles = PRODUITS.filter((p) => filtre === 'Tout' || p.cat === filtre).slice(0, 8);

  return (
    <div className="overflow-x-hidden">
      {/* Navigation */}
      <header className="mx-auto flex max-w-7xl items-center justify-between px-4 py-5 sm:px-6">
        <Logo />
        <nav className="hidden gap-9 text-sm font-semibold text-encre-700 md:flex">
          <a href="#catalogue" className="hover:text-souk-700">Catalogue</a>
          <a href="#acteurs" className="hover:text-souk-700">Acteurs</a>
          <a href="#livraison" className="hover:text-souk-700">Livraison</a>
          <a href="#contact" className="hover:text-souk-700">Contact</a>
        </nav>
        <div className="flex items-center gap-2">
          <Link to="/login" className="px-3 py-2 text-sm font-semibold text-souk-800 hover:underline">Connexion</Link>
          <Link to="/register" className="rounded-full bg-souk-700 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-souk-800">
            Créer un compte
          </Link>
        </div>
      </header>

      {/* Héros */}
      <section className="mx-auto grid max-w-7xl items-center gap-10 px-4 pb-20 pt-6 sm:px-6 lg:grid-cols-[1.05fr_1fr]">
        <div className="monte">
          <span className="inline-flex items-center gap-2 rounded-full border border-souk-200 bg-white/80 px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider text-souk-800">
            <span className="h-2 w-2 rounded-full bg-tomate-500" /> Marché de gros · Maroc
          </span>
          <h1 className="mt-6 text-5xl font-extrabold leading-[1.04] text-souk-900 sm:text-6xl xl:text-7xl">
            Le marché de gros,
            <span className="block text-terre-500">à portée de main.</span>
          </h1>
          <p className="mt-6 max-w-lg text-lg leading-relaxed text-encre-600">
            Des centaines de kilos de fruits et légumes frais, commandés directement auprès des fermes et coopératives,
            pesés à la livraison puis vendus au détail depuis votre boutique.
          </p>
          <div className="mt-8 flex flex-wrap items-center gap-3">
            <Link to="/register" className="rounded-full bg-souk-700 px-7 py-3.5 text-sm font-bold text-white shadow-carte transition hover:-translate-y-0.5 hover:bg-souk-800">
              Commencer gratuitement
            </Link>
            <a href="#catalogue" className="rounded-full border-2 border-souk-700/30 px-7 py-3.5 text-sm font-bold text-souk-800 transition hover:border-souk-700 hover:bg-white">
              Voir le catalogue
            </a>
          </div>
          <dl className="mt-12 flex flex-wrap gap-x-10 gap-y-4 border-t border-encre-200 pt-6">
            {[['4', 'espaces dédiés'], ['2 %', 'tolérance de pesée'], ['100 %', 'sans papier']].map(([n, l]) => (
              <div key={l}>
                <dt className="font-display text-3xl font-extrabold text-souk-800">{n}</dt>
                <dd className="text-xs font-medium uppercase tracking-wide text-encre-500">{l}</dd>
              </div>
            ))}
          </dl>
        </div>

        <div className="relative mx-auto h-[30rem] w-full max-w-xl sm:h-[36rem]" aria-hidden="true">
          <div className="absolute inset-x-[6%] bottom-0 top-0 rounded-t-full rounded-b-[2.5rem] bg-gradient-to-b from-souk-200 via-souk-100 to-terre-100 ring-1 ring-souk-300/60" />
          <div className="absolute inset-x-[16%] bottom-8 top-12 rounded-t-full border border-white/70" />
          <Cutout nom="ananas" className="absolute bottom-[14%] left-[2%] z-10 h-[52%] flotte" />
          <Cutout nom="raisin" className="absolute right-[6%] top-[8%] z-10 h-[38%] flotte" style={{ animationDelay: '.8s' }} />
          <Cutout nom="tomates" className="absolute bottom-[4%] left-[22%] z-20 w-[56%]" />
          <Cutout nom="orange" className="absolute bottom-[3%] right-[2%] z-30 w-[26%] flotte" style={{ animationDelay: '1.4s' }} />
          <Cutout nom="poivrons" className="absolute right-[4%] top-[40%] z-10 w-[34%]" />
          <Cutout nom="carottes" className="absolute left-[8%] top-[18%] z-0 w-[30%] -rotate-12" />
          <div className="absolute -left-1 bottom-[10%] z-40 rounded-2xl bg-white p-3.5 shadow-carte sm:-left-4">
            <p className="text-[11px] font-bold uppercase tracking-wide text-encre-500">Tomates · offre du jour</p>
            <p className="font-display text-2xl font-extrabold text-souk-800">4,80 DH <span className="text-xs font-medium text-encre-500">/ kg</span></p>
          </div>
        </div>
      </section>

      {/* Catalogue */}
      <section id="catalogue" className="bg-white/70 py-20">
        <div className="mx-auto max-w-7xl px-4 sm:px-6">
          <div className="flex flex-wrap items-end justify-between gap-6">
            <div>
              <p className="text-xs font-bold uppercase tracking-widest text-terre-500">Catalogue</p>
              <h2 className="mt-2 text-4xl font-bold text-souk-900 sm:text-5xl">Les favoris du marché</h2>
            </div>
            <div role="tablist" aria-label="Filtrer les produits" className="flex gap-2">
              {FILTRES.map((f) => (
                <button
                  key={f}
                  type="button"
                  role="tab"
                  aria-selected={filtre === f}
                  onClick={() => setFiltre(f)}
                  className={`rounded-full px-4 py-2 text-sm font-semibold transition ${
                    filtre === f ? 'bg-souk-700 text-white shadow-sm' : 'bg-souk-50 text-souk-800 hover:bg-souk-100'
                  }`}
                >
                  {f}
                </button>
              ))}
            </div>
          </div>

          <div className="mt-10 grid grid-cols-2 gap-4 lg:grid-cols-4 lg:gap-6">
            {visibles.map((p, i) => (
              <article
                key={p.slug}
                className={`group relative overflow-hidden rounded-3xl p-4 shadow-sm ring-1 transition duration-300 hover:-translate-y-1.5 hover:shadow-carte sm:p-5 ${
                  i === 1 ? 'bg-souk-700 text-white ring-souk-800' : 'bg-gradient-to-b from-white to-souk-50 ring-encre-200/70'
                }`}
              >
                {p.badge ? (
                  <span className={`absolute left-4 top-4 z-10 rounded-full px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider ${i === 1 ? 'bg-terre-400 text-souk-900' : 'bg-terre-100 text-terre-700'}`}>
                    {p.badge}
                  </span>
                ) : null}
                <div className="flex h-40 items-center justify-center sm:h-48">
                  <Cutout nom={p.slug} className="max-h-full max-w-[85%] transition duration-500 group-hover:scale-110" />
                </div>
                <div className="mt-3 flex items-baseline justify-between">
                  <p className="font-display text-xl font-extrabold">{p.prix} <span className="text-xs font-medium opacity-70">DH/kg</span></p>
                  <p className="text-xs font-semibold opacity-70">min. {p.min}</p>
                </div>
                <div className="mt-1 flex items-end justify-between gap-2">
                  <h3 className="font-display text-lg font-bold leading-tight">{p.nom}</h3>
                  <Link
                    to="/register"
                    aria-label={`Commander ${p.nom}`}
                    className={`shrink-0 rounded-lg px-3 py-1.5 text-xs font-bold transition ${i === 1 ? 'bg-terre-400 text-souk-900 hover:bg-terre-300' : 'bg-souk-700 text-white hover:bg-souk-800'}`}
                  >
                    Commander
                  </Link>
                </div>
                <div className={`absolute inset-x-0 bottom-0 translate-y-full px-5 py-4 text-xs transition duration-300 group-hover:translate-y-0 ${i === 1 ? 'bg-souk-900 text-souk-100' : 'bg-souk-800 text-souk-100'}`}>
                  <strong className="text-white">Origine :</strong> {p.origine} · <strong className="text-white">Disponible :</strong> {p.dispo}
                </div>
              </article>
            ))}
          </div>

          <div className="mt-10 text-center">
            <Link to="/register" className="inline-block rounded-full bg-terre-400 px-8 py-3 text-sm font-bold text-souk-900 shadow-sm transition hover:bg-terre-300">
              Voir toutes les offres
            </Link>
            <p className="mt-3 text-xs text-encre-500">Prix et quantités indicatifs : les offres réelles sont publiées par les fournisseurs.</p>
          </div>
        </div>
      </section>

      {/* Acteurs */}
      <section id="acteurs" className="mx-auto max-w-7xl px-4 py-20 sm:px-6">
        <p className="text-xs font-bold uppercase tracking-widest text-terre-500">Acteurs</p>
        <h2 className="mt-2 max-w-2xl text-4xl font-bold text-souk-900 sm:text-5xl">Un espace pour chaque acteur du marché.</h2>
        <div className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          {ACTEURS.map((a, i) => (
            <article key={a.nom} className="group rounded-3xl border border-encre-200 bg-white p-6 transition hover:-translate-y-1 hover:shadow-carte">
              <div className={`flex h-32 items-center justify-center rounded-2xl ${['bg-souk-100', 'bg-terre-100', 'bg-souk-50', 'bg-kraft'][i]}`}>
                <Cutout nom={a.img} className="max-h-24 max-w-[70%] transition group-hover:scale-110" />
              </div>
              <h3 className="mt-5 font-display text-xl font-bold text-souk-900">{a.nom}</h3>
              <p className="mt-2 text-sm leading-relaxed text-encre-600">{a.txt}</p>
            </article>
          ))}
        </div>
      </section>

      {/* Livraison */}
      <section id="livraison" className="bg-souk-800 py-20 text-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6">
          <p className="text-xs font-bold uppercase tracking-widest text-terre-300">Livraison</p>
          <h2 className="mt-2 max-w-2xl text-4xl font-bold sm:text-5xl">De l’offre à la caisse, en quatre temps.</h2>
          <ol className="relative mt-12 grid gap-8 md:grid-cols-4">
            <div className="absolute left-0 right-0 top-6 hidden h-px bg-white/20 md:block" />
            {ETAPES.map(([n, t, d]) => (
              <li key={n} className="relative">
                <span className="relative z-10 flex h-12 w-12 items-center justify-center rounded-full bg-terre-400 font-display text-lg font-extrabold text-souk-900">{n}</span>
                <h3 className="mt-5 text-lg font-bold">{t}</h3>
                <p className="mt-1 text-sm text-souk-100">{d}</p>
              </li>
            ))}
          </ol>

          <div className="mt-16 grid items-center gap-8 rounded-3xl bg-white/10 p-8 ring-1 ring-white/15 md:grid-cols-[1.4fr_1fr] md:p-10">
            <div>
              <h3 className="font-display text-3xl font-bold">Un poids juste, des fournisseurs fiables.</h3>
              <p className="mt-3 text-souk-100">
                Chaque manque au-delà de la tolérance déclenche un strike, vérifié par le responsable du marché. Alerte à 3,
                suspension possible à 5, expiration après 6 mois.
              </p>
            </div>
            <div className="flex items-end justify-center gap-3" aria-label="Exemple de strikes">
              {[1, 2, 3, 4, 5].map((i) => (
                <div key={i} className={`w-11 rounded-t-xl ${i < 3 ? 'bg-souk-300' : i < 5 ? 'bg-terre-300' : 'bg-tomate-500'}`} style={{ height: `${36 + i * 22}px` }} />
              ))}
            </div>
          </div>
        </div>
      </section>

      {/* Contact */}
      <footer id="contact" className="bg-kraft/60 py-14">
        <div className="mx-auto grid max-w-7xl gap-10 px-4 sm:px-6 md:grid-cols-3">
          <div>
            <Logo />
            <p className="mt-3 max-w-xs text-sm text-encre-600">Plateforme de vente en gros de fruits et légumes — projet académique.</p>
          </div>
          <div className="text-sm text-encre-600">
            <p className="font-bold text-souk-900">Accès</p>
            <p className="mt-2"><Link to="/login" className="hover:underline">Connexion</Link></p>
            <p><Link to="/register" className="hover:underline">Créer un compte</Link></p>
          </div>
          <div className="text-sm text-encre-600">
            <p className="font-bold text-souk-900">Contact</p>
            <p className="mt-2">contact@souk.ma</p>
            <p>Fès, Maroc</p>
          </div>
        </div>
      </footer>
    </div>
  );
}
