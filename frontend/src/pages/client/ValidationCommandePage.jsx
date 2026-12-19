import { useState } from 'react';
import { Link, Navigate } from 'react-router-dom';
import { panierApi } from '../../api/panierApi';
import { Alerte, Badge, Carte, Champ, Chargement } from '../../components/ui';
import { useAuth } from '../../context/AuthContext';
import { usePanier } from '../../context/PanierContext';
import { useAction } from '../../hooks/useAction';
import {
  LIBELLES_MODE_LIVRAISON,
  LIBELLES_STATUT_COMMANDE,
  dateDuJour,
  formaterKg,
  formaterMontant,
} from '../../i18n/libelles';
import {
  classesBoutonPrimaire,
  classesBoutonSecondaire,
  classesChamp,
} from '../../styles/ui';
import { BarreClient } from './BarreClient';
import { TON_STATUT_COMMANDE } from './commun';

const ETAPES = ['Livraison', 'Récapitulatif', 'Confirmation'];

function Indicateur({ etape }) {
  return (
    <ol className="flex flex-wrap items-center gap-2 text-sm" aria-label="Étapes de la commande">
      {ETAPES.map((libelle, index) => {
        const actif = index === etape;
        const fait = index < etape;

        return (
          <li key={libelle} className="flex items-center gap-2">
            <span
              aria-current={actif ? 'step' : undefined}
              className={`flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold ${
                actif
                  ? 'bg-souk-700 text-white'
                  : fait
                    ? 'bg-souk-100 text-souk-800'
                    : 'bg-encre-100 text-encre-500'
              }`}
            >
              {fait ? '✓' : index + 1}
            </span>
            <span className={actif ? 'font-semibold text-souk-900' : 'text-encre-500'}>{libelle}</span>
            {index < ETAPES.length - 1 ? <span className="mx-1 h-px w-8 bg-encre-200" aria-hidden="true" /> : null}
          </li>
        );
      })}
    </ol>
  );
}

export function ValidationCommandePage() {
  const { utilisateur } = useAuth();
  const { panier, pret, viderLocalement } = usePanier();

  const [etape, setEtape] = useState(0);
  const [mode, setMode] = useState('livraison');
  const [adresse, setAdresse] = useState(
    [utilisateur?.adresse, utilisateur?.ville].filter(Boolean).join(', '),
  );
  const [telephone, setTelephone] = useState(utilisateur?.telephone ?? '');
  const [dateSouhaitee, setDateSouhaitee] = useState('');
  const [commandesCreees, setCommandesCreees] = useState(null);

  const validation = useAction((donnees) => panierApi.validerPanier(donnees));

  if (!pret) {
    return <Chargement message="Chargement de votre panier…" />;
  }

  // Un panier vide n'a rien à valider (sauf juste après la confirmation).
  if (commandesCreees === null && panier.lignes.length === 0) {
    return <Navigate to="/client/panier" replace />;
  }

  const adresseOk = mode === 'retrait' || adresse.trim().length >= 5;
  const telephoneOk = /^[0-9+ ().-]{8,20}$/.test(telephone.trim());
  const etape1Valide = adresseOk && telephoneOk;

  async function confirmer() {
    const creees = await validation.executer({
      mode_livraison: mode,
      adresse: mode === 'livraison' ? adresse.trim() : undefined,
      telephone_contact: telephone.trim(),
      date_souhaitee: dateSouhaitee || undefined,
    });

    if (creees) {
      setCommandesCreees(creees);
      viderLocalement();
      setEtape(2);
    }
  }

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-3xl font-bold text-souk-900">Passer la commande</h1>
        <p className="mt-1 text-sm text-encre-600">Livraison à domicile ou retrait, paiement à la réception.</p>
      </div>

      <BarreClient />
      <Indicateur etape={etape} />

      {etape === 0 ? (
        <Carte titre="Comment voulez-vous recevoir votre commande ?">
          <div className="space-y-4">
            <fieldset className="grid gap-3 sm:grid-cols-2">
              <legend className="sr-only">Mode de réception</legend>
              {[
                ['livraison', 'Livraison à domicile', 'Un livreur apporte votre commande à votre adresse.'],
                ['retrait', 'Retrait chez le fournisseur', 'Vous récupérez votre commande dès qu’elle est prête.'],
              ].map(([cle, titre, texte]) => (
                <label
                  key={cle}
                  className={`cursor-pointer rounded-xl border p-4 transition ${
                    mode === cle
                      ? 'border-souk-500 bg-souk-50 ring-2 ring-souk-200'
                      : 'border-encre-200 bg-white hover:border-souk-300'
                  }`}
                >
                  <input
                    type="radio"
                    name="mode"
                    value={cle}
                    checked={mode === cle}
                    onChange={() => setMode(cle)}
                    className="sr-only"
                  />
                  <span className="block font-semibold text-souk-900">{titre}</span>
                  <span className="mt-1 block text-sm text-encre-600">{texte}</span>
                </label>
              ))}
            </fieldset>

            {mode === 'livraison' ? (
              <Champ libelle="Adresse de livraison" aide="Rue, numéro, quartier et ville.">
                <input
                  type="text"
                  value={adresse}
                  maxLength={255}
                  onChange={(e) => setAdresse(e.target.value)}
                  className={classesChamp}
                  placeholder="12 rue des Oliviers, Fès"
                />
              </Champ>
            ) : null}

            <div className="grid gap-4 sm:grid-cols-2">
              <Champ libelle="Téléphone de contact" aide="Pour vous joindre au sujet de la commande.">
                <input
                  type="tel"
                  value={telephone}
                  onChange={(e) => setTelephone(e.target.value)}
                  className={classesChamp}
                />
              </Champ>
              <Champ libelle="Date souhaitée (facultatif)">
                <input
                  type="date"
                  min={dateDuJour()}
                  value={dateSouhaitee}
                  onChange={(e) => setDateSouhaitee(e.target.value)}
                  className={classesChamp}
                />
              </Champ>
            </div>

            {!telephoneOk && telephone ? <Alerte ton="alerte">Le numéro de téléphone n’est pas valide.</Alerte> : null}

            <div className="flex justify-between gap-3">
              <Link to="/client/panier" className={classesBoutonSecondaire}>
                Retour au panier
              </Link>
              <button type="button" disabled={!etape1Valide} onClick={() => setEtape(1)} className={classesBoutonPrimaire}>
                Continuer
              </button>
            </div>
          </div>
        </Carte>
      ) : null}

      {etape === 1 ? (
        <div className="space-y-5">
          <Carte titre="Récapitulatif">
            <dl className="mb-4 grid gap-3 text-sm sm:grid-cols-3">
              <div>
                <dt className="text-xs uppercase tracking-wide text-encre-500">Réception</dt>
                <dd className="font-semibold text-souk-900">{LIBELLES_MODE_LIVRAISON[mode]}</dd>
              </div>
              <div>
                <dt className="text-xs uppercase tracking-wide text-encre-500">
                  {mode === 'livraison' ? 'Adresse' : 'Contact'}
                </dt>
                <dd className="font-semibold text-souk-900">{mode === 'livraison' ? adresse : telephone}</dd>
              </div>
              <div>
                <dt className="text-xs uppercase tracking-wide text-encre-500">Téléphone</dt>
                <dd className="font-semibold text-souk-900">{telephone}</dd>
              </div>
            </dl>

            <ul className="divide-y divide-encre-100 text-sm">
              {panier.lignes.map((ligne) => (
                <li key={ligne.offre_id} className="flex items-center justify-between gap-3 py-2">
                  <span>
                    {ligne.produit_nom} <span className="text-encre-500">× {formaterKg(ligne.quantite_kg)} kg</span>
                  </span>
                  <span className="font-semibold">{formaterMontant(ligne.sous_total)} DH</span>
                </li>
              ))}
            </ul>

            <p className="mt-4 flex items-center justify-between border-t border-encre-100 pt-3 text-base">
              <span className="font-semibold text-souk-900">Total à payer</span>
              <span className="font-display text-2xl font-extrabold text-souk-800">{formaterMontant(panier.total)} DH</span>
            </p>
          </Carte>

          {panier.groupes.length > 1 ? (
            <Alerte ton="info">
              Votre panier sera réparti en {panier.groupes.length} commandes, une par fournisseur, suivies séparément.
            </Alerte>
          ) : null}
          <Alerte ton="neutre">Paiement en espèces à la {mode === 'livraison' ? 'livraison' : 'récupération'}.</Alerte>
          {validation.erreur ? <Alerte>{validation.erreur}</Alerte> : null}

          <div className="flex justify-between gap-3">
            <button type="button" onClick={() => setEtape(0)} disabled={validation.enCours} className={classesBoutonSecondaire}>
              Modifier
            </button>
            <button type="button" onClick={confirmer} disabled={validation.enCours} className={classesBoutonPrimaire}>
              {validation.enCours ? 'Envoi en cours…' : 'Confirmer la commande'}
            </button>
          </div>
        </div>
      ) : null}

      {etape === 2 && commandesCreees ? (
        <Carte titre="Commande confirmée 🎉" description="Chaque fournisseur va maintenant accepter votre commande.">
          <ul className="divide-y divide-encre-100">
            {commandesCreees.map((commande) => (
              <li key={commande.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                <div>
                  <p className="font-semibold text-souk-900">Commande n° {commande.id}</p>
                  <p className="text-xs text-encre-500">
                    Fournisseur #{commande.fournisseur_id} · {commande.lignes?.length ?? 0} produit(s)
                  </p>
                </div>
                <div className="flex items-center gap-3">
                  <Badge ton={TON_STATUT_COMMANDE[commande.statut] ?? 'neutre'}>
                    {LIBELLES_STATUT_COMMANDE[commande.statut] ?? commande.statut}
                  </Badge>
                  <span className="font-semibold">{formaterMontant(commande.montant_total)} DH</span>
                  <Link to={`/client/commandes/${commande.id}`} className={classesBoutonSecondaire}>
                    Suivre
                  </Link>
                </div>
              </li>
            ))}
          </ul>
          <div className="mt-5 flex flex-wrap gap-3">
            <Link to="/client/commandes" className={classesBoutonPrimaire}>
              Voir mes commandes
            </Link>
            <Link to="/client/panier" className={classesBoutonSecondaire}>
              Continuer mes achats
            </Link>
          </div>
        </Carte>
      ) : null}
    </div>
  );
}
