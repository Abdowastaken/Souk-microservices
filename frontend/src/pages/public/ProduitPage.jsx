import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, ShoppingBasket } from 'lucide-react';
import { catalogueApi } from '../../api/catalogueApi';
import { useAuth } from '../../context/AuthContext';
import { photosProduit } from '../../config/photosProduits';
import { useRequete } from '../../hooks/useRequete';
import { LIBELLES_CATEGORIE, LIBELLES_QUALITE, formaterDate, formaterKg, formaterPrixKg } from '../../i18n/libelles';
import { TEXTES_PUBLIC, TEXTES_UI } from '../../i18n/textes';
import { Feuille } from '../../components/illustrations/Produce';
import { Photo } from '../../components/Photo';
import { EnTetePublic, PiedDePage } from '../../components/PublicLayout';
import { Alerte, Badge, Button, Card, Skeleton, Table } from '../../components/ui';
import { classesBoutonAccent } from '../../styles/ui';

const T = TEXTES_PUBLIC.produit;
const TON_QUALITE = { extra: 'accent', premiere: 'succes', deuxieme: 'neutre' };

/** Fiche produit publique : GET /catalogue/public/produits/{id} (offres actives triées par prix). */
export function ProduitPage() {
  const { produitId } = useParams();
  const { utilisateur } = useAuth();
  const [qualite, setQualite] = useState('');
  const requete = useRequete(`produit-public-${produitId}`, (signal) => catalogueApi.produitPublic(produitId, signal));
  const produit = requete.donnees;
  const offres = (produit?.offres ?? []).filter((offre) => !qualite || offre.qualite === qualite);
  const qualitesPresentes = [...new Set((produit?.offres ?? []).map((offre) => offre.qualite))];
  const photo = produit ? photosProduit(produit.nom)[0] : null;

  return (
    <div className="min-h-screen">
      <EnTetePublic />
      <main id="contenu" className="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <Link to="/catalogue" className="inline-flex items-center gap-1.5 text-sm font-semibold text-souk-700 hover:underline">
          <ArrowLeft aria-hidden="true" className="h-4 w-4" />
          {T.retour}
        </Link>

        {requete.erreur ? (
          <Alerte action={<Button variante="secondaire" onClick={requete.recharger}>{TEXTES_UI.reessayer}</Button>}>
            {requete.erreur === 'Ressource introuvable.' ? T.introuvable : requete.erreur}
          </Alerte>
        ) : requete.chargement || !produit ? (
          <div className="grid gap-6 lg:grid-cols-[2fr_3fr]">
            <Skeleton className="aspect-[4/3] w-full rounded-2xl" />
            <div className="space-y-3">
              <Skeleton className="h-10 w-1/2" />
              <Skeleton className="h-24 w-full" />
            </div>
          </div>
        ) : (
          <>
            <section className="grid items-start gap-6 lg:grid-cols-[2fr_3fr]">
              <div className="overflow-hidden rounded-2xl border border-encre-200/70 bg-kraft shadow-carte">
                <div className="aspect-[4/3]">
                  {photo ? (
                    <Photo src={photo} alt={produit.nom} className="h-full w-full" repli={<div className="flex h-full items-center justify-center"><Feuille className="h-20 w-20" /></div>} />
                  ) : (
                    <div className="flex h-full items-center justify-center"><Feuille className="h-20 w-20" /></div>
                  )}
                </div>
              </div>
              <div>
                <Badge ton={produit.categorie === 'fruit' ? 'accent' : 'succes'}>{LIBELLES_CATEGORIE[produit.categorie]}</Badge>
                <h1 className="mt-3 font-display text-4xl font-semibold">{produit.nom}</h1>
                <p className="mt-2 text-encre-600">{TEXTES_PUBLIC.catalogue.offres(produit.nombre_offres)}</p>
                <dl className="mt-6 grid grid-cols-3 gap-3">
                  {[
                    [T.prixMin, produit.prix_kg.min],
                    [T.prixMoyen, produit.prix_kg.moyen],
                    [T.prixMax, produit.prix_kg.max],
                  ].map(([libelle, valeur]) => (
                    <div key={libelle} className="rounded-xl border border-encre-200/70 bg-white p-3 sm:p-4">
                      <dt className="text-xs font-medium text-encre-500">{libelle}</dt>
                      <dd className="mt-1 font-display text-lg font-semibold tabular-nums text-encre-900 sm:text-xl">{formaterPrixKg(valeur)}</dd>
                    </div>
                  ))}
                </dl>
                {!utilisateur ? (
                  <Link to="/register" className={`${classesBoutonAccent} mt-6`}>
                    <ShoppingBasket aria-hidden="true" className="h-4 w-4" />
                    {T.commander}
                  </Link>
                ) : null}
              </div>
            </section>

            <Card
              titre={T.offres}
              description={T.offresDescription}
              actions={
                qualitesPresentes.length > 1 ? (
                  <div role="group" aria-label={T.qualite} className="flex flex-wrap gap-1.5">
                    {['', ...qualitesPresentes].map((cle) => (
                      <button
                        key={cle || 'toutes'}
                        type="button"
                        aria-pressed={qualite === cle}
                        onClick={() => setQualite(cle)}
                        className={`rounded-full px-3 py-1.5 text-xs font-semibold ring-1 ring-inset transition ${
                          qualite === cle ? 'bg-souk-600 text-white ring-souk-600' : 'bg-white text-encre-700 ring-encre-200 hover:bg-souk-50'
                        }`}
                      >
                        {cle ? LIBELLES_QUALITE[cle] : T.toutes}
                      </button>
                    ))}
                  </div>
                ) : null
              }
            >
              <Table
                legende={T.offres}
                vide={qualite ? T.aucuneOffreQualite : T.aucuneOffre}
                lignes={offres}
                colonnes={[
                  { cle: 'qualite', libelle: T.colonnes.qualite, rendu: (o) => <Badge ton={TON_QUALITE[o.qualite]}>{LIBELLES_QUALITE[o.qualite] ?? o.qualite}</Badge> },
                  { cle: 'prix', libelle: T.colonnes.prix, alignement: 'droite', rendu: (o) => <span className="font-semibold text-encre-900">{formaterPrixKg(o.prix_kg)}</span> },
                  { cle: 'disponible', libelle: T.colonnes.disponible, alignement: 'droite', rendu: (o) => `${formaterKg(o.quantite_disponible_kg, 0)} kg` },
                  { cle: 'minimum', libelle: T.colonnes.minimum, alignement: 'droite', rendu: (o) => `${formaterKg(o.quantite_min_kg, 0)} kg` },
                  { cle: 'date', libelle: T.colonnes.date, rendu: (o) => formaterDate(o.date_disponibilite) },
                ]}
              />
            </Card>
          </>
        )}
      </main>
      <PiedDePage />
    </div>
  );
}
