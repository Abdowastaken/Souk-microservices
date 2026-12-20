import { Link, Navigate } from 'react-router-dom';
import { ArrowRight, Bike, ClipboardList, PackageCheck, Scale, ShoppingBasket, Store, Tags, Truck, UserRound } from 'lucide-react';
import { catalogueApi } from '../../api/catalogueApi';
import { accueilPourRole } from '../../config/acces';
import { useAuth } from '../../context/AuthContext';
import { useRequete } from '../../hooks/useRequete';
import { LIBELLES_ROLE } from '../../i18n/libelles';
import { TEXTES_LANDING, TEXTES_UI } from '../../i18n/textes';
import { CarteProduitPublic } from '../../components/CarteProduitPublic';
import { Cutout } from '../../components/Cutout';
import { EnTetePublic, PiedDePage } from '../../components/PublicLayout';
import { Alerte, Button, Chargement, EmptyState, Skeleton } from '../../components/ui';
import { classesBoutonAccent, classesBoutonPrimaire, classesBoutonSecondaire } from '../../styles/ui';

const T = TEXTES_LANDING;
const ICONES_ETAPES = [Tags, ClipboardList, Scale, PackageCheck];
const ESPACES = [
  ['marchand', Store, 'bg-souk-50 text-souk-700'],
  ['fournisseur', Truck, 'bg-agrume-50 text-agrume-700'],
  ['client', UserRound, 'bg-ardoise-50 text-ardoise-700'],
  ['livreur', Bike, 'bg-terre-50 text-terre-700'],
];
const APERCU = 8;

export function LandingPage() {
  const { utilisateur, chargement } = useAuth();

  if (chargement) {
    return <div className="flex min-h-screen items-center justify-center"><Chargement /></div>;
  }
  if (utilisateur) {
    return <Navigate to={accueilPourRole(utilisateur.role)} replace />;
  }

  return (
    <div className="min-h-screen overflow-x-hidden">
      <EnTetePublic ancres />
      <main id="contenu">
        <Heros />
        <Fonctionnement />
        <Espaces />
        <ApercuCatalogue />
        <section className="mx-auto mt-20 max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="motif-zellige-clair relative overflow-hidden rounded-3xl bg-souk-800 px-6 py-12 text-center sm:px-12">
            <h2 className="font-display text-3xl font-semibold text-white sm:text-4xl">{T.finTitre}</h2>
            <p className="mx-auto mt-3 max-w-xl text-souk-100">{T.finTexte}</p>
            <Link to="/register" className={`${classesBoutonAccent} mt-7`}>
              {T.cta}
              <ArrowRight aria-hidden="true" className="h-4 w-4" />
            </Link>
          </div>
        </section>
      </main>
      <PiedDePage />
    </div>
  );
}

function Heros() {
  return (
    <section className="motif-zellige relative">
      <div className="mx-auto grid max-w-7xl items-center gap-10 px-4 pb-16 pt-10 sm:px-6 lg:grid-cols-[1.1fr_1fr] lg:px-8 lg:pb-24 lg:pt-16">
        <div className="animate-monter">
          <span className="inline-flex items-center gap-2 rounded-full border border-souk-200 bg-white px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider text-souk-800">
            <span aria-hidden="true" className="h-2 w-2 rounded-full bg-agrume-500" />
            {T.surtitre}
          </span>
          <h1 className="mt-6 font-display text-5xl font-semibold leading-[1.05] sm:text-6xl xl:text-7xl">
            {T.titre}
            <span className="block text-souk-600">{T.titreAccent}</span>
          </h1>
          <p className="mt-6 max-w-xl text-lg leading-relaxed text-encre-600">{T.accroche}</p>
          <div className="mt-8 flex flex-wrap gap-3">
            <Link to="/register" className={`${classesBoutonPrimaire} px-6 py-3 text-base`}>
              {T.cta}
              <ArrowRight aria-hidden="true" className="h-4 w-4" />
            </Link>
            <Link to="/catalogue" className={`${classesBoutonSecondaire} px-6 py-3 text-base`}>
              <ShoppingBasket aria-hidden="true" className="h-4 w-4" />
              {T.ctaCatalogue}
            </Link>
          </div>
        </div>

        <div aria-hidden="true" className="relative mx-auto h-80 w-full max-w-lg sm:h-[26rem]">
          <div className="absolute inset-6 rounded-[2.5rem] bg-gradient-to-br from-souk-100 via-creme to-agrume-100" />
          <Cutout nom="ananas" className="flotte absolute bottom-10 left-[4%] h-[62%]" />
          <Cutout nom="tomates" className="absolute bottom-4 left-[24%] z-10 w-[46%]" />
          <Cutout nom="orange" className="flotte absolute bottom-6 right-[4%] z-20 w-[28%] [animation-delay:1s]" />
          <Cutout nom="poivrons" className="absolute bottom-[38%] right-[6%] w-[34%]" />
          <Cutout nom="raisin" className="absolute bottom-[42%] left-[30%] h-[44%]" />
        </div>
      </div>
    </section>
  );
}

function Fonctionnement() {
  return (
    <section id="fonctionnement" className="mx-auto max-w-7xl scroll-mt-24 px-4 pt-16 sm:px-6 lg:px-8">
      <h2 className="font-display text-3xl font-semibold sm:text-4xl">{T.fonctionnement}</h2>
      <p className="mt-2 text-encre-600">{T.fonctionnementDescription}</p>
      <ol className="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
        {T.etapes.map(([titre, texte], index) => {
          const Icone = ICONES_ETAPES[index];

          return (
            <li key={titre} className="relative rounded-2xl border border-encre-200/70 bg-white p-6 shadow-carte">
              <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-souk-50 text-souk-700">
                <Icone aria-hidden="true" className="h-5 w-5" />
              </span>
              <p className="mt-4 text-xs font-bold uppercase tracking-wider text-agrume-700">
                {String(index + 1).padStart(2, '0')}
              </p>
              <h3 className="mt-1 font-display text-lg font-semibold">{titre}</h3>
              <p className="mt-2 text-sm text-encre-600">{texte}</p>
            </li>
          );
        })}
      </ol>
    </section>
  );
}

function Espaces() {
  return (
    <section id="espaces" className="mx-auto max-w-7xl scroll-mt-24 px-4 pt-20 sm:px-6 lg:px-8">
      <h2 className="font-display text-3xl font-semibold sm:text-4xl">{T.espaces}</h2>
      <p className="mt-2 text-encre-600">{T.espacesDescription}</p>
      <ul className="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
        {ESPACES.map(([role, Icone, couleurs]) => (
          <li key={role} className="flex flex-col rounded-2xl border border-encre-200/70 bg-white p-6 shadow-carte">
            <span className={`flex h-12 w-12 items-center justify-center rounded-2xl ${couleurs}`}>
              <Icone aria-hidden="true" className="h-6 w-6" />
            </span>
            <h3 className="mt-4 font-display text-xl font-semibold">{LIBELLES_ROLE[role]}</h3>
            <p className="mt-2 flex-1 text-sm text-encre-600">{T.roles[role]}</p>
            <Link
              to={`/register?role=${role}`}
              className="mt-5 inline-flex items-center gap-1 text-sm font-semibold text-souk-700 hover:underline"
            >
              {T.rejoindre}
              <span className="sr-only"> : {LIBELLES_ROLE[role]}</span>
              <ArrowRight aria-hidden="true" className="h-4 w-4" />
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}

/** Aperçu alimenté par GET /catalogue/public/produits : aucun produit écrit en dur. */
function ApercuCatalogue() {
  const requete = useRequete('landing-apercu', (signal) => catalogueApi.produitsPublics({ tri: 'prix', par_page: APERCU }, signal));
  const produits = (requete.donnees?.produits ?? []).filter((produit) => produit.nombre_offres > 0);

  return (
    <section id="catalogue" className="mx-auto max-w-7xl scroll-mt-24 px-4 pt-20 sm:px-6 lg:px-8">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h2 className="font-display text-3xl font-semibold sm:text-4xl">{T.apercu}</h2>
          <p className="mt-2 text-encre-600">{T.apercuDescription}</p>
        </div>
        <Link to="/catalogue" className={classesBoutonSecondaire}>
          {T.toutVoir}
          <ArrowRight aria-hidden="true" className="h-4 w-4" />
        </Link>
      </div>

      <div className="mt-8">
        {requete.erreur ? (
          <Alerte action={<Button variante="secondaire" onClick={requete.recharger}>{TEXTES_UI.reessayer}</Button>}>{requete.erreur}</Alerte>
        ) : requete.chargement ? (
          <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4" aria-busy="true">
            {Array.from({ length: 4 }, (_, i) => <Skeleton key={i} className="h-72 w-full rounded-2xl" />)}
          </div>
        ) : produits.length === 0 ? (
          <EmptyState titre={T.apercuVide} />
        ) : (
          <ul className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
            {produits.map((produit) => (
              <li key={produit.id} className="flex">
                <CarteProduitPublic produit={produit} />
              </li>
            ))}
          </ul>
        )}
      </div>
    </section>
  );
}
