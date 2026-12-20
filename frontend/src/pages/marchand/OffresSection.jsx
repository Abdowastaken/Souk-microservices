import { useMemo, useState } from 'react';
import { catalogueApi } from '../../api/catalogueApi';
import { commandesApi } from '../../api/commandesApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_QUALITE,
  dateDuJour,
  formaterKg,
  formaterMontant,
  montantLigne,
  totalLignes,
} from '../../i18n/libelles';
import { Alerte, Badge, Carte, Champ, Chargement, EtatVide } from '../../components/ui';
import { Reveal } from '../../components/Reveal';
import { VignetteOffre } from '../../components/PhotosOffre';
import { NIVEAUX_QUALITE, TRIS_OFFRES, repartitionQualite, trierOffres } from '../../lib/qualite';
import { CarteOffre, Etoiles } from './CarteOffre';
import {
  classesBoutonDanger,
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesChamp,
  classesChampCompact,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

export function OffresSection() {
  const [categorie, setCategorie] = useState('');
  const [produitId, setProduitId] = useState('');
  const [qualite, setQualite] = useState('');
  const [quantites, setQuantites] = useState({});
  const [panier, setPanier] = useState([]);
  const [modeLivraison, setModeLivraison] = useState('livraison');
  const [dateSouhaitee, setDateSouhaitee] = useState('');
  const [adresse, setAdresse] = useState('');
  const [erreurPanier, setErreurPanier] = useState(null);
  const [message, setMessage] = useState(null);
  const [vue, setVue] = useState('cartes');
  const [tri, setTri] = useState('qualite');

  const produits = useRequete('produits-marchand', () =>
    catalogueApi.listerProduits(),
  );

  const offres = useRequete(
    `offres-${categorie}-${produitId}-${qualite}`,
    () =>
      catalogueApi.listerOffres({
        categorie,
        produit_id: produitId || undefined,
        qualite,
      }),
  );

  const creer = useAction((donnees) =>
    commandesApi.creerCommande(donnees),
  );

  const produitsAffiches = useMemo(
    () =>
      (produits.donnees ?? []).filter(
        (produit) => !categorie || produit.categorie === categorie,
      ),
    [produits.donnees, categorie],
  );

  const total = totalLignes(
    panier.map((ligne) => ({
      quantite: ligne.quantite,
      prix: ligne.offre.prix_kg,
    })),
  );

  const fournisseurPanier = panier[0]?.offre.fournisseur_id ?? null;

  function ajouter(offre) {
    setErreurPanier(null);
    setMessage(null);

    const saisie = quantites[offre.id] ?? '';
    const quantite = Number(saisie.replace(',', '.'));

    if (!saisie || Number.isNaN(quantite) || quantite <= 0) {
      setErreurPanier('Saisissez une quantité strictement positive.');
      return;
    }

    if (quantite < Number(offre.quantite_min_kg)) {
      setErreurPanier(
        `La quantité minimum pour « ${offre.produit?.nom ?? 'ce produit'} » est de ${formaterKg(offre.quantite_min_kg)} kg.`,
      );
      return;
    }

    if (quantite > Number(offre.quantite_disponible_kg)) {
      setErreurPanier(
        `Il ne reste que ${formaterKg(offre.quantite_disponible_kg)} kg disponibles.`,
      );
      return;
    }

    if (fournisseurPanier && fournisseurPanier !== offre.fournisseur_id) {
      setErreurPanier(
        'Une commande ne peut concerner qu’un seul fournisseur. Videz le panier pour changer de fournisseur.',
      );
      return;
    }

    setPanier((precedent) => {
      const existante = precedent.find((ligne) => ligne.offre.id === offre.id);

      if (existante) {
        return precedent.map((ligne) =>
          ligne.offre.id === offre.id
            ? { ...ligne, quantite: saisie }
            : ligne,
        );
      }

      return [...precedent, { offre, quantite: saisie }];
    });

    setQuantites((precedent) => ({ ...precedent, [offre.id]: '' }));
  }

  function retirer(offreId) {
    setPanier((precedent) =>
      precedent.filter((ligne) => ligne.offre.id !== offreId),
    );
  }

  function viderPanier() {
    setPanier([]);
    setErreurPanier(null);
  }

  async function soumettre(evenement) {
    evenement.preventDefault();
    setErreurPanier(null);
    setMessage(null);

    if (panier.length === 0) {
      setErreurPanier('Le panier est vide.');
      return;
    }

    if (modeLivraison === 'livraison' && adresse.trim() === '') {
      setErreurPanier('L’adresse de livraison est obligatoire.');
      return;
    }

    const resultat = await creer.executer({
      mode_livraison: modeLivraison,
      date_souhaitee: dateSouhaitee || undefined,
      adresse: adresse.trim() || undefined,
      lignes: panier.map((ligne) => ({
        offre_id: ligne.offre.id,
        quantite_kg: ligne.quantite,
      })),
    });

    if (resultat) {
      setMessage(
        `Commande #${resultat.id} envoyée au fournisseur pour ${formaterMontant(resultat.montant_total)}.`,
      );
      viderPanier();
      setAdresse('');
      setDateSouhaitee('');
      offres.recharger();
    }
  }

  const listeOffres = useMemo(() => offres.donnees ?? [], [offres.donnees]);
  const listeTriee = useMemo(() => trierOffres(listeOffres, tri), [listeOffres, tri]);
  const repartition = useMemo(() => repartitionQualite(listeOffres), [listeOffres]);
  const rangs = useMemo(
    () => new Map(listeTriee.map((offre, i) => [offre.id, i + 1])),
    [listeTriee],
  );

  return (
    <div className="space-y-5">
      <Carte
        titre="Offres disponibles"
        description="Filtrez par catégorie, produit et qualité. Toutes les lignes d’une commande doivent venir du même fournisseur."
      >
        <div className="grid gap-3 sm:grid-cols-3">
          <Champ libelle="Catégorie">
            <select
              value={categorie}
              onChange={(evenement) => {
                setCategorie(evenement.target.value);
                setProduitId('');
              }}
              className={classesChamp}
            >
              <option value="">Toutes</option>
              <option value="legume">Légumes</option>
              <option value="fruit">Fruits</option>
              <option value="autre">Autres</option>
            </select>
          </Champ>
          <Champ libelle="Produit">
            <select
              value={produitId}
              onChange={(evenement) => setProduitId(evenement.target.value)}
              className={classesChamp}
            >
              <option value="">Tous les produits</option>
              {produitsAffiches.map((produit) => (
                <option key={produit.id} value={produit.id}>
                  {produit.nom}
                </option>
              ))}
            </select>
          </Champ>
          <Champ libelle="Qualité">
            <select
              value={qualite}
              onChange={(evenement) =>
                setQualite(evenement.target.value)
              }
              className={classesChamp}
            >
              <option value="">Toutes</option>
              <option value="extra">Extra</option>
              <option value="premiere">Première</option>
              <option value="deuxieme">Deuxième</option>
            </select>
          </Champ>
        </div>

        {offres.erreur ? <Alerte>{offres.erreur}</Alerte> : null}
        {erreurPanier ? <Alerte>{erreurPanier}</Alerte> : null}
        {message ? <Alerte ton="succes">{message}</Alerte> : null}
        {offres.chargement ? <Chargement /> : null}

        {!offres.chargement && listeOffres.length === 0 ? (
          <EtatVide>Aucune offre ne correspond à ces filtres.</EtatVide>
        ) : null}

        {listeOffres.length > 0 ? (
          <div className="mt-4 flex flex-wrap items-end justify-between gap-3 border-t border-encre-100 pt-4">
            <div className="flex flex-wrap items-end gap-3">
              <Champ libelle="Classer par">
                <select
                  value={tri}
                  onChange={(evenement) => setTri(evenement.target.value)}
                  className={classesChamp}
                >
                  {TRIS_OFFRES.map((option) => (
                    <option key={option.cle} value={option.cle}>
                      {option.libelle}
                    </option>
                  ))}
                </select>
              </Champ>
              <div className="flex flex-wrap gap-2 pb-0.5" aria-label="Répartition par qualité">
                {repartition.map((niveau) => (
                  <span
                    key={niveau.cle}
                    className="inline-flex items-center gap-1.5 rounded-full border border-encre-200 bg-white px-3 py-1.5 text-xs font-semibold text-encre-700"
                  >
                    <span className="text-agrume-700"><Etoiles qualite={niveau.cle} /></span>
                    {LIBELLES_QUALITE[niveau.cle]} · {niveau.total}
                  </span>
                ))}
              </div>
            </div>
            <div role="tablist" aria-label="Affichage des offres" className="flex gap-1 rounded-lg border border-encre-200 bg-white p-1">
              {[
                ['cartes', 'Cartes & photos'],
                ['tableau', 'Tableau'],
              ].map(([cle, libelle]) => (
                <button
                  key={cle}
                  type="button"
                  role="tab"
                  aria-selected={vue === cle}
                  onClick={() => setVue(cle)}
                  className={`rounded-md px-3 py-1.5 text-sm font-semibold transition ${
                    vue === cle ? 'bg-souk-700 text-white shadow-sm' : 'text-encre-600 hover:bg-souk-50'
                  }`}
                >
                  {libelle}
                </button>
              ))}
            </div>
          </div>
        ) : null}

        {listeOffres.length > 0 && vue === 'cartes' ? (
          <div className="mt-5 space-y-8">
            {tri === 'qualite'
              ? NIVEAUX_QUALITE.map((niveau) => {
                  const groupe = listeTriee.filter((offre) => offre.qualite === niveau.cle);

                  if (groupe.length === 0) {
                    return null;
                  }

                  return (
                    <section key={niveau.cle} aria-label={`Qualité ${LIBELLES_QUALITE[niveau.cle]}`}>
                      <Reveal className="mb-3 flex items-baseline gap-3 border-b border-encre-200 pb-2">
                        <h3 className="font-display text-xl font-bold text-souk-900">
                          <span className="mr-2 text-agrume-700"><Etoiles qualite={niveau.cle} /></span>
                          {LIBELLES_QUALITE[niveau.cle]}
                        </h3>
                        <p className="text-xs text-encre-500">
                          {niveau.resume} · {groupe.length} offre{groupe.length > 1 ? 's' : ''}
                        </p>
                      </Reveal>
                      <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {groupe.map((offre, i) => (
                          <Reveal key={offre.id} delai={Math.min(i, 7) * 70}>
                            <CarteOffre
                              offre={offre}
                              rang={rangs.get(offre.id)}
                              quantite={quantites[offre.id] ?? ''}
                              onQuantite={(valeur) =>
                                setQuantites((precedent) => ({ ...precedent, [offre.id]: valeur }))
                              }
                              onAjouter={() => ajouter(offre)}
                              dansPanier={panier.some((ligne) => ligne.offre.id === offre.id)}
                            />
                          </Reveal>
                        ))}
                      </div>
                    </section>
                  );
                })
              : (
                <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                  {listeTriee.map((offre, i) => (
                    <Reveal key={offre.id} delai={Math.min(i, 7) * 70}>
                      <CarteOffre
                        offre={offre}
                        rang={rangs.get(offre.id)}
                        quantite={quantites[offre.id] ?? ''}
                        onQuantite={(valeur) =>
                          setQuantites((precedent) => ({ ...precedent, [offre.id]: valeur }))
                        }
                        onAjouter={() => ajouter(offre)}
                        dansPanier={panier.some((ligne) => ligne.offre.id === offre.id)}
                      />
                    </Reveal>
                  ))}
                </div>
              )}
          </div>
        ) : null}

        {listeOffres.length > 0 && vue === 'tableau' ? (
          <div className="mt-3 overflow-x-auto">
            <table className={classesTableau}>
              <thead>
                <tr>
                  <th className={classesTh}>Rang</th>
                  <th className={classesTh}>Photo</th>
                  <th className={classesTh}>Produit</th>
                  <th className={classesTh}>Qualité</th>
                  <th className={classesTh}>Prix / kg</th>
                  <th className={classesTh}>Disponible</th>
                  <th className={classesTh}>Minimum</th>
                  <th className={classesTh}>Fournisseur</th>
                  <th className={classesTh}>Quantité (kg)</th>
                  <th className={classesTh}>Panier</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {listeTriee.map((offre) => (
                  <tr key={offre.id}>
                    <td className={classesTd}>
                      <span className="font-bold text-souk-800">#{rangs.get(offre.id)}</span>
                    </td>
                    <td className={classesTd}>
                      <VignetteOffre offre={offre} />
                    </td>
                    <td className={classesTd}>
                      <span className="font-medium text-encre-900">
                        {offre.produit?.nom ?? `Produit #${offre.produit_id}`}
                      </span>
                    </td>
                    <td className={classesTd}>
                      <Badge ton="neutre">{LIBELLES_QUALITE[offre.qualite]}</Badge>
                    </td>
                    <td className={classesTd}>{formaterMontant(offre.prix_kg)}</td>
                    <td className={classesTd}>
                      {formaterKg(offre.quantite_disponible_kg)} kg
                    </td>
                    <td className={classesTd}>
                      {formaterKg(offre.quantite_min_kg)} kg
                    </td>
                    <td className={classesTd}>#{offre.fournisseur_id}</td>
                    <td className={classesTd}>
                      <input
                        type="number"
                        min={0}
                        step="0.001"
                        value={quantites[offre.id] ?? ''}
                        onChange={(evenement) =>
                          setQuantites((precedent) => ({
                            ...precedent,
                            [offre.id]: evenement.target.value,
                          }))
                        }
                        className={`w-24 ${classesChampCompact}`}
                        placeholder="0.000"
                      />
                    </td>
                    <td className={classesTd}>
                      <button
                        type="button"
                        onClick={() => ajouter(offre)}
                        className={classesBoutonSecondaire}
                      >
                        Ajouter
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : null}
      </Carte>

      <Carte
        titre="Panier"
        description={
          fournisseurPanier
            ? `Fournisseur #${fournisseurPanier}`
            : 'Ajoutez au moins une offre pour commander.'
        }
        actions={
          panier.length > 0 ? (
            <button
              type="button"
              onClick={viderPanier}
              className={classesBoutonDanger}
            >
              Vider
            </button>
          ) : null
        }
      >
        {panier.length === 0 ? (
          <EtatVide>Le panier est vide.</EtatVide>
        ) : (
          <form onSubmit={(evenement) => void soumettre(evenement)} className="space-y-4">
            {creer.erreur ? <Alerte>{creer.erreur}</Alerte> : null}

            <div className="overflow-x-auto">
              <table className={classesTableau}>
                <thead>
                  <tr>
                    <th className={classesTh}>Produit</th>
                    <th className={classesTh}>Quantité</th>
                    <th className={classesTh}>Prix / kg</th>
                    <th className={classesTh}>Sous-total</th>
                    <th className={classesTh} />
                  </tr>
                </thead>
                <tbody className="divide-y divide-encre-100">
                  {panier.map((ligne) => (
                    <tr key={ligne.offre.id}>
                      <td className={classesTd}>
                        {ligne.offre.produit?.nom ??
                          `Produit #${ligne.offre.produit_id}`}
                      </td>
                      <td className={classesTd}>
                        {formaterKg(ligne.quantite)} kg
                      </td>
                      <td className={classesTd}>
                        {formaterMontant(ligne.offre.prix_kg)}
                      </td>
                      <td className={classesTd}>
                        {formaterMontant(
                          montantLigne(ligne.quantite, ligne.offre.prix_kg),
                        )}
                      </td>
                      <td className={classesTd}>
                        <button
                          type="button"
                          onClick={() => retirer(ligne.offre.id)}
                          className={classesBoutonSecondaire}
                        >
                          Retirer
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
                <tfoot>
                  <tr>
                    <td className={classesTd} colSpan={3}>
                      <span className="font-semibold text-encre-900">Total</span>
                    </td>
                    <td className={classesTd} colSpan={2}>
                      <span className="font-semibold text-encre-900">
                        {formaterMontant(total)}
                      </span>
                    </td>
                  </tr>
                </tfoot>
              </table>
            </div>

            <div className="grid gap-4 sm:grid-cols-3">
              <Champ libelle="Mode de livraison">
                <select
                  value={modeLivraison}
                  onChange={(evenement) =>
                    setModeLivraison(evenement.target.value)
                  }
                  className={classesChamp}
                >
                  <option value="livraison">Livraison</option>
                  <option value="retrait">Retrait sur place</option>
                </select>
              </Champ>
              <Champ libelle="Date souhaitée (facultatif)">
                <input
                  type="date"
                  min={dateDuJour()}
                  value={dateSouhaitee}
                  onChange={(evenement) => setDateSouhaitee(evenement.target.value)}
                  className={classesChamp}
                />
              </Champ>
              <Champ
                libelle={
                  modeLivraison === 'livraison'
                    ? 'Adresse de livraison'
                    : 'Adresse (facultatif)'
                }
              >
                <input
                  required={modeLivraison === 'livraison'}
                  value={adresse}
                  onChange={(evenement) => setAdresse(evenement.target.value)}
                  className={classesChamp}
                />
              </Champ>
            </div>

            <button
              type="submit"
              disabled={creer.enCours}
              className={classesBoutonPrimaire}
            >
              {creer.enCours ? 'Envoi…' : 'Envoyer la commande'}
            </button>
          </form>
        )}
      </Carte>
    </div>
  );
}
