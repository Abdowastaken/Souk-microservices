import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { commandesApi } from '../../api/commandesApi';
import { Alerte, Badge, Carte, Chargement } from '../../components/ui';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_MODE_LIVRAISON,
  LIBELLES_STATUT_COMMANDE,
  formaterDate,
  formaterDateHeure,
  formaterKg,
  formaterMontant,
} from '../../i18n/libelles';
import { classesBoutonDanger, classesBoutonSecondaire } from '../../styles/ui';
import { BarreClient } from './BarreClient';
import {
  STATUTS_ANNULABLES_CLIENT,
  TON_STATUT_COMMANDE,
  etapesSuivi,
  indexEtape,
} from './commun';

const LIBELLES_LIVRAISON = {
  planifiee: 'Planifiée',
  en_cours: 'En cours',
  terminee: 'Terminée',
};

function Suivi({ commande }) {
  const etapes = etapesSuivi(commande.mode_livraison);
  const courant = indexEtape(commande.statut);

  if (courant === -1) {
    return (
      <Alerte ton="neutre">
        {commande.statut === 'refusee'
          ? 'Le fournisseur a refusé cette commande.'
          : 'Cette commande a été annulée.'}
      </Alerte>
    );
  }

  return (
    <ol className="grid gap-3 sm:grid-cols-5">
      {etapes.map((etape, index) => {
        const fait = index <= courant;

        return (
          <li key={etape.cle} className="flex items-center gap-3 sm:flex-col sm:items-start sm:gap-2">
            <span
              className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-bold ${
                fait ? 'bg-souk-700 text-white' : 'bg-encre-100 text-encre-500'
              }`}
              aria-current={index === courant ? 'step' : undefined}
            >
              {fait ? '✓' : index + 1}
            </span>
            <span className={`text-sm ${fait ? 'font-semibold text-souk-900' : 'text-encre-500'}`}>{etape.libelle}</span>
          </li>
        );
      })}
    </ol>
  );
}

export function DetailCommandeClientPage() {
  const { id } = useParams();
  const [confirmer, setConfirmer] = useState(false);

  const { donnees: commande, chargement, erreur, recharger } = useRequete(
    `commande-client-${id}`,
    () => commandesApi.detailCommande(id),
  );
  const annulation = useAction((commandeId) => commandesApi.annulerCommande(commandeId));

  async function annuler() {
    const resultat = await annulation.executer(id);
    setConfirmer(false);

    if (resultat) {
      recharger();
    }
  }

  return (
    <div className="space-y-5">
      <div>
        <Link to="/client/commandes" className="text-sm font-medium text-souk-700 hover:underline">
          ← Mes commandes
        </Link>
        <h1 className="mt-1 text-3xl font-bold text-souk-900">Commande n° {id}</h1>
      </div>

      <BarreClient />

      {erreur ? <Alerte>{erreur}</Alerte> : null}
      {chargement && !commande ? <Chargement message="Chargement de la commande…" /> : null}

      {commande ? (
        <>
          <Carte
            titre="Suivi"
            actions={
              <Badge ton={TON_STATUT_COMMANDE[commande.statut] ?? 'neutre'}>
                {LIBELLES_STATUT_COMMANDE[commande.statut] ?? commande.statut}
              </Badge>
            }
          >
            <Suivi commande={commande} />
          </Carte>

          <div className="grid gap-5 lg:grid-cols-[1fr_20rem]">
            <Carte titre="Produits">
              <ul className="divide-y divide-encre-100 text-sm">
                {(commande.lignes ?? []).map((ligne) => (
                  <li key={ligne.id} className="flex items-center justify-between gap-3 py-2.5">
                    <span>
                      <span className="font-semibold text-souk-900">{ligne.produit_nom}</span>{' '}
                      <span className="text-encre-500">
                        {formaterKg(ligne.quantite_kg)} kg × {formaterMontant(ligne.prix_kg)} DH
                      </span>
                    </span>
                    <span className="font-semibold">
                      {formaterMontant(Number(ligne.quantite_kg) * Number(ligne.prix_kg))} DH
                    </span>
                  </li>
                ))}
              </ul>
              <p className="mt-3 flex justify-between border-t border-encre-100 pt-3 text-base">
                <span className="font-semibold text-souk-900">Total</span>
                <span className="font-display text-xl font-extrabold text-souk-800">
                  {formaterMontant(commande.montant_total)} DH
                </span>
              </p>
            </Carte>

            <Carte titre="Livraison">
              <dl className="space-y-3 text-sm">
                <div>
                  <dt className="text-xs uppercase tracking-wide text-encre-500">Mode</dt>
                  <dd className="font-semibold">{LIBELLES_MODE_LIVRAISON[commande.mode_livraison]}</dd>
                </div>
                {commande.adresse_livraison ? (
                  <div>
                    <dt className="text-xs uppercase tracking-wide text-encre-500">Adresse</dt>
                    <dd className="font-semibold">{commande.adresse_livraison}</dd>
                  </div>
                ) : null}
                {commande.telephone_contact ? (
                  <div>
                    <dt className="text-xs uppercase tracking-wide text-encre-500">Contact</dt>
                    <dd className="font-semibold">{commande.telephone_contact}</dd>
                  </div>
                ) : null}
                <div>
                  <dt className="text-xs uppercase tracking-wide text-encre-500">État de la livraison</dt>
                  <dd className="font-semibold">
                    {LIBELLES_LIVRAISON[commande.livraison?.statut] ?? '—'}
                  </dd>
                </div>
                <div>
                  <dt className="text-xs uppercase tracking-wide text-encre-500">Date prévue</dt>
                  <dd className="font-semibold">{formaterDate(commande.livraison?.date_prevue ?? commande.date_souhaitee)}</dd>
                </div>
                {commande.livraison?.date_reelle ? (
                  <div>
                    <dt className="text-xs uppercase tracking-wide text-encre-500">Livrée le</dt>
                    <dd className="font-semibold">{formaterDate(commande.livraison.date_reelle)}</dd>
                  </div>
                ) : null}
                <div>
                  <dt className="text-xs uppercase tracking-wide text-encre-500">Commande passée le</dt>
                  <dd className="font-semibold">{formaterDateHeure(commande.created_at)}</dd>
                </div>
              </dl>

              {STATUTS_ANNULABLES_CLIENT.includes(commande.statut) ? (
                <div className="mt-5 space-y-2">
                  {annulation.erreur ? <Alerte>{annulation.erreur}</Alerte> : null}
                  {confirmer ? (
                    <div className="flex items-center gap-2">
                      <button type="button" disabled={annulation.enCours} onClick={annuler} className={classesBoutonDanger}>
                        Confirmer l’annulation
                      </button>
                      <button type="button" onClick={() => setConfirmer(false)} className={classesBoutonSecondaire}>
                        Non
                      </button>
                    </div>
                  ) : (
                    <button type="button" onClick={() => setConfirmer(true)} className={classesBoutonDanger}>
                      Annuler la commande
                    </button>
                  )}
                  <p className="text-xs text-encre-500">Annulation possible tant que le fournisseur n’a pas accepté.</p>
                </div>
              ) : null}
            </Carte>
          </div>
        </>
      ) : null}
    </div>
  );
}
