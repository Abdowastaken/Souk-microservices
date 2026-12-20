import { useState } from 'react';
import { Link, Navigate, useNavigate } from 'react-router-dom';
import { ArrowLeft, Bike, Check, Store } from 'lucide-react';
import { marcheApi } from '../../api/marcheApi';
import { panierApi } from '../../api/panierApi';
import { SelecteurPosition } from '../../components/carte/SelecteurPosition';
import { Alerte, Button, Card, Input, Skeleton, Textarea } from '../../components/ui';
import { useAuth } from '../../context/AuthContext';
import { usePanier } from '../../context/PanierContext';
import { useToast } from '../../context/ToastContext';
import { useFormulaireApi } from '../../hooks/useFormulaireApi';
import { useRequete } from '../../hooks/useRequete';
import { LIBELLES_MODE_RECEPTION, dateDuJour, formaterCoordonnee, formaterDH, formaterKg } from '../../i18n/libelles';
import { TEXTES_ACHAT } from '../../i18n/textes';
import { classesBoutonSecondaire } from '../../styles/ui';
import { additionner, grouperParMarchand } from './commun';

const T = TEXTES_ACHAT.validation;
const MODES = ['retrait', 'livraison'];

function Indicateur({ etape }) {
  return (
    <ol className="flex flex-wrap items-center gap-2 text-sm" aria-label={T.titre}>
      {T.etapes.map((libelle, index) => {
        const actif = index === etape;
        const fait = index < etape;

        return (
          <li key={libelle} className="flex items-center gap-2">
            <span
              aria-current={actif ? 'step' : undefined}
              className={`flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold ${
                actif ? 'bg-souk-600 text-white' : fait ? 'bg-souk-100 text-souk-800' : 'bg-encre-100 text-encre-600'
              }`}
            >
              {fait ? <Check aria-hidden="true" className="h-4 w-4" /> : index + 1}
            </span>
            <span className={actif ? 'font-semibold text-encre-900' : 'text-encre-600'}>{libelle}</span>
            {index < T.etapes.length - 1 ? <span aria-hidden="true" className="mx-1 h-px w-8 bg-encre-200" /> : null}
          </li>
        );
      })}
    </ol>
  );
}

/** Lignes refusées par un 409 stock_insuffisant (détails renvoyés par le serveur). */
function StockInsuffisant({ conflit }) {
  const lignes = Array.isArray(conflit?.details) ? conflit.details : [];

  return (
    <Alerte
      titre={conflit.message}
      action={<Link to="/client/panier" className={classesBoutonSecondaire}>{T.retourPanier}</Link>}
    >
      <p>{T.stockInsuffisant}</p>
      {lignes.length ? (
        <ul className="mt-2 list-disc space-y-0.5 pl-5">
          {lignes.map((ligne) => (
            <li key={ligne.stock_id}>
              <span className="font-semibold">{ligne.produit_nom}</span> : {T.demande(formaterKg(ligne.demande_kg))},{' '}
              {T.disponibleKg(formaterKg(ligne.disponible_kg))}
            </li>
          ))}
        </ul>
      ) : null}
    </Alerte>
  );
}

/**
 * Validation du panier (reprise de b70cf22) : retrait ou livraison,
 * coordonnées préremplies depuis le profil, puis vérification et envoi.
 * POST /commandes/client/panier/valider réserve le stock et crée une
 * commande par marchand du panier (même marché), tout ou rien.
 */
export function ValidationCommandePage() {
  const { utilisateur } = useAuth();
  const { panier, pret, apresValidation, recharger } = usePanier();
  const { afficher } = useToast();
  const navigate = useNavigate();

  const [etape, setEtape] = useState(0);
  const [valeurs, setValeurs] = useState(() => ({
    mode_reception: MODES.includes(utilisateur.client?.mode_reception_prefere) ? utilisateur.client.mode_reception_prefere : 'livraison',
    telephone_contact: utilisateur.telephone ?? '',
    adresse_livraison: utilisateur.adresse ?? '',
    ville: utilisateur.ville ?? '',
    note: '',
    date_souhaitee: '',
  }));
  // Repère de livraison posé par le client (obligatoire en livraison).
  const [destination, setDestination] = useState(null);
  // La carte s'ouvre sur le marché du panier (coordonnées de /marches/publics).
  const marches = useRequete('marches-publics', (signal) => marcheApi.listerMarchesPublics(signal));
  const envoi = useFormulaireApi(panierApi.validerPanier);
  const changer = (champ) => (evenement) => setValeurs((v) => ({ ...v, [champ]: evenement.target.value }));

  if (!pret) {
    return (
      <Card>
        <Skeleton className="h-40 w-full" />
      </Card>
    );
  }

  if (panier.lignes.length === 0) {
    return <Navigate to="/client/panier" replace />;
  }

  const livraison = valeurs.mode_reception === 'livraison';
  const total = livraison ? additionner(panier.sous_total, panier.frais_livraison) : Number(panier.sous_total);
  const e = envoi.erreurs;
  const completes =
    valeurs.telephone_contact.trim() && (!livraison || (valeurs.adresse_livraison.trim() && valeurs.ville.trim() && destination));
  const marche = (marches.donnees ?? []).find((m) => String(m.id) === String(panier.marche_id));
  const centreMarche = marche?.latitude != null && marche?.longitude != null ? { latitude: marche.latitude, longitude: marche.longitude } : null;
  const erreurDestination = e.destination_latitude ?? e.destination_longitude;
  const groupes = grouperParMarchand(panier.lignes);
  const plusieurs = groupes.length > 1;
  const texteFrais = plusieurs && panier.frais_livraison_par_commande
    ? T.fraisMultiples(
        formaterDH(panier.frais_livraison),
        formaterDH(panier.frais_livraison_par_commande),
        groupes.length,
      )
    : T.frais(formaterDH(panier.frais_livraison));

  async function confirmer() {
    const commandes = await envoi.executer({
      mode_reception: valeurs.mode_reception,
      telephone_contact: valeurs.telephone_contact.trim(),
      adresse_livraison: livraison ? valeurs.adresse_livraison.trim() : null,
      ville: livraison ? valeurs.ville.trim() : null,
      destination_latitude: livraison ? destination?.latitude ?? null : null,
      destination_longitude: livraison ? destination?.longitude ?? null : null,
      note: valeurs.note.trim() || null,
      date_souhaitee: valeurs.date_souhaitee || null,
    });

    if (commandes?.length) {
      // Naviguer d'abord : relu vide, le panier renverrait sinon vers /client/panier.
      // Une commande : son détail ; plusieurs (un par marchand) : l'historique.
      if (commandes.length === 1) {
        afficher(T.confirmee(commandes[0].id));
        navigate(`/client/commandes/${commandes[0].id}`, { replace: true });
      } else {
        afficher(T.confirmees(commandes.map((c) => c.id)));
        navigate('/client/commandes', { replace: true });
      }
      void apresValidation();
      return;
    }

    // Erreurs de champ : retour au formulaire. Stock changé : panier relu.
    setEtape(0);
    void recharger();
  }

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Indicateur etape={etape} />
        <Link to="/client/panier" className="inline-flex items-center gap-1.5 text-sm font-semibold text-souk-700 hover:underline">
          <ArrowLeft aria-hidden="true" className="h-4 w-4" />
          {T.retourPanier}
        </Link>
      </div>

      {envoi.conflit?.code === 'stock_insuffisant' ? (
        <StockInsuffisant conflit={envoi.conflit} />
      ) : envoi.erreur ? (
        <Alerte>{Object.keys(e).length ? T.corriger : envoi.erreur}</Alerte>
      ) : null}

      {etape === 0 ? (
        <Card titre={T.reception} description={T.prerempli}>
          <form
            noValidate
            className="space-y-5"
            onSubmit={(ev) => {
              ev.preventDefault();
              if (completes) {
                setEtape(1);
              }
            }}
          >
            <fieldset className="grid gap-3 sm:grid-cols-2">
              <legend className="sr-only">{T.reception}</legend>
              {MODES.map((mode) => {
                const [titre, texte] = T.modes[mode];
                const Icone = mode === 'livraison' ? Bike : Store;
                const choisi = valeurs.mode_reception === mode;

                return (
                  <label
                    key={mode}
                    className={`flex cursor-pointer gap-3 rounded-2xl border p-4 transition focus-within:ring-2 focus-within:ring-souk-300 ${
                      choisi ? 'border-souk-500 bg-souk-50 ring-2 ring-souk-200' : 'border-encre-200 bg-white hover:border-souk-300'
                    }`}
                  >
                    <input
                      type="radio"
                      name="mode_reception"
                      value={mode}
                      checked={choisi}
                      onChange={changer('mode_reception')}
                      className="sr-only"
                    />
                    <Icone aria-hidden="true" className="mt-0.5 h-5 w-5 shrink-0 text-souk-700" />
                    <span>
                      <span className="block font-semibold text-encre-900">{titre}</span>
                      <span className="mt-1 block text-sm text-encre-600">{texte}</span>
                      {mode === 'livraison' ? (
                        <span className="mt-1 block text-xs font-semibold text-agrume-700">{texteFrais}</span>
                      ) : null}
                    </span>
                  </label>
                );
              })}
            </fieldset>
            {e.mode_reception ? <p className="text-xs font-medium text-tomate-700">{e.mode_reception}</p> : null}

            <div className="grid gap-4 sm:grid-cols-2">
              <Input
                libelle={T.telephone}
                aide={T.telephoneAide}
                required
                type="tel"
                autoComplete="tel"
                value={valeurs.telephone_contact}
                onChange={changer('telephone_contact')}
                erreur={e.telephone_contact}
              />
              <Input
                libelle={T.dateSouhaitee}
                type="date"
                min={dateDuJour()}
                value={valeurs.date_souhaitee}
                onChange={changer('date_souhaitee')}
                erreur={e.date_souhaitee}
              />
              {livraison ? (
                <>
                  <div className="sm:col-span-2">
                    <Input
                      libelle={T.adresse}
                      aide={T.adresseAide}
                      required
                      maxLength={255}
                      autoComplete="street-address"
                      value={valeurs.adresse_livraison}
                      onChange={changer('adresse_livraison')}
                      erreur={e.adresse_livraison}
                    />
                  </div>
                  <Input
                    libelle={T.ville}
                    required
                    maxLength={100}
                    autoComplete="address-level2"
                    value={valeurs.ville}
                    onChange={changer('ville')}
                    erreur={e.ville}
                  />
                  <div className="sm:col-span-2">
                    <SelecteurPosition
                      valeur={destination}
                      onChange={setDestination}
                      centre={centreMarche}
                      lieu={marche ? [marche.nom, marche.ville].filter(Boolean).join(', ') : null}
                      libelle={T.destination}
                      aide={T.destinationAide}
                      erreur={erreurDestination}
                      required
                    />
                    {!destination && !erreurDestination ? <p className="mt-1 text-xs text-encre-600">{T.destinationRequise}</p> : null}
                  </div>
                </>
              ) : null}
              <div className="sm:col-span-2">
                <Textarea
                  libelle={T.note}
                  aide={T.noteAide}
                  rows={3}
                  maxLength={500}
                  value={valeurs.note}
                  onChange={changer('note')}
                  erreur={e.note}
                />
              </div>
            </div>

            <div className="flex justify-end">
              <Button type="submit" disabled={!completes}>{T.continuer}</Button>
            </div>
          </form>
        </Card>
      ) : (
        <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
          <Card
            titre={T.recap}
            description={
              <>
                {plusieurs
                  ? TEXTES_ACHAT.panier.plusieursMarchands(groupes.length)
                  : TEXTES_ACHAT.chezMarchand(groupes[0].marchand_nom ?? panier.marchand_nom, groupes[0].marchand_id)}
                {panier.marche_nom ? ` · ${panier.marche_nom}` : ''}
              </>
            }
          >
            {plusieurs ? <Alerte ton="info">{T.commandesSeparees(groupes.length)}</Alerte> : null}
            <div className="space-y-4">
              {groupes.map((groupe) => (
                <div key={groupe.marchand_id ?? 'inconnu'}>
                  {plusieurs ? (
                    <h3 className="mt-3 inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-encre-500">
                      <Store aria-hidden="true" className="h-3.5 w-3.5" />
                      {TEXTES_ACHAT.chezMarchand(groupe.marchand_nom, groupe.marchand_id)}
                    </h3>
                  ) : null}
                  <ul className="divide-y divide-encre-100 text-sm">
                    {groupe.lignes.map((ligne) => (
                      <li key={ligne.stock_id} className="flex items-center justify-between gap-3 py-2.5">
                        <span>
                          <span className="font-semibold text-encre-900">{ligne.produit_nom}</span>{' '}
                          <span className="text-encre-500">× {formaterKg(ligne.quantite_kg)} kg</span>
                        </span>
                        <span className="font-semibold tabular-nums">{formaterDH(ligne.sous_total)}</span>
                      </li>
                    ))}
                  </ul>
                </div>
              ))}
            </div>
            <dl className="mt-4 grid gap-3 border-t border-encre-100 pt-4 text-sm sm:grid-cols-2">
              <div>
                <dt className="text-xs uppercase tracking-wide text-encre-500">{T.reception}</dt>
                <dd className="font-semibold">{LIBELLES_MODE_RECEPTION[valeurs.mode_reception]}</dd>
              </div>
              <div>
                <dt className="text-xs uppercase tracking-wide text-encre-500">{T.telephone}</dt>
                <dd className="font-semibold">{valeurs.telephone_contact}</dd>
              </div>
              {livraison ? (
                <div className="sm:col-span-2">
                  <dt className="text-xs uppercase tracking-wide text-encre-500">{T.adresse}</dt>
                  <dd className="font-semibold">{`${valeurs.adresse_livraison}, ${valeurs.ville}`}</dd>
                </div>
              ) : null}
              {livraison && destination ? (
                <div className="sm:col-span-2">
                  <dt className="text-xs uppercase tracking-wide text-encre-500">{T.destination}</dt>
                  <dd className="font-semibold">
                    {T.destinationPlacee} · {formaterCoordonnee(destination.latitude)}, {formaterCoordonnee(destination.longitude)}
                  </dd>
                </div>
              ) : null}
              {valeurs.note.trim() ? (
                <div className="sm:col-span-2">
                  <dt className="text-xs uppercase tracking-wide text-encre-500">{T.note}</dt>
                  <dd>{valeurs.note}</dd>
                </div>
              ) : null}
            </dl>
          </Card>

          <aside className="h-fit space-y-4 rounded-2xl border border-encre-200/70 bg-white p-5 shadow-carte">
            <dl className="space-y-2 text-sm">
              <div className="flex justify-between">
                <dt className="text-encre-600">{TEXTES_ACHAT.panier.sousTotal}</dt>
                <dd className="tabular-nums">{formaterDH(panier.sous_total)}</dd>
              </div>
              {livraison ? (
                <div className="flex justify-between">
                  <dt className="text-encre-600">
                    {TEXTES_ACHAT.panier.fraisLivraison}
                    {plusieurs ? <span className="block text-xs text-encre-500">{T.fraisDetail(formaterDH(panier.frais_livraison_par_commande), groupes.length)}</span> : null}
                  </dt>
                  <dd className="tabular-nums">{formaterDH(panier.frais_livraison)}</dd>
                </div>
              ) : null}
              <div className="flex items-baseline justify-between border-t border-encre-100 pt-2">
                <dt className="font-semibold text-encre-900">{T.total}</dt>
                <dd className="font-display text-2xl font-semibold tabular-nums text-souk-800">{formaterDH(total)}</dd>
              </div>
            </dl>
            <p className="text-xs text-encre-500">{TEXTES_ACHAT.panier.paiement}</p>
            <Button className="w-full" icone={Check} enCours={envoi.enCours} onClick={() => void confirmer()}>
              {envoi.enCours ? T.enCours : T.confirmer}
            </Button>
            <Button variante="secondaire" className="w-full" disabled={envoi.enCours} onClick={() => setEtape(0)}>
              {T.modifier}
            </Button>
          </aside>
        </div>
      )}
    </div>
  );
}
