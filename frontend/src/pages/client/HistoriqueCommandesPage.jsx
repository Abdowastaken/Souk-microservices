import { useState } from 'react';
import { Link } from 'react-router-dom';
import { commandesApi } from '../../api/commandesApi';
import { panierApi } from '../../api/panierApi';
import { Alerte, Badge, Carte, Chargement, EtatVide } from '../../components/ui';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import {
  LIBELLES_MODE_LIVRAISON,
  LIBELLES_STATUT_COMMANDE,
  formaterDateHeure,
  formaterMontant,
} from '../../i18n/libelles';
import {
  classesBoutonDanger,
  classesBoutonSecondaire,
  classesChampCompact,
  classesLibelle,
} from '../../styles/ui';
import { BarreClient } from './BarreClient';
import {
  OPTIONS_STATUT,
  STATUTS_ANNULABLES_CLIENT,
  TON_STATUT_COMMANDE,
} from './commun';

const PAR_PAGE = 8;

function Pastille({ libelle, valeur, ton = 'text-souk-900' }) {
  return (
    <div className="rounded-xl border border-encre-200/80 bg-white/90 px-4 py-3 shadow-sm">
      <p className="text-[11px] font-semibold uppercase tracking-wider text-encre-500">{libelle}</p>
      <p className={`font-display text-2xl font-extrabold ${ton}`}>{valeur}</p>
    </div>
  );
}

export function HistoriqueCommandesPage() {
  const [statut, setStatut] = useState('');
  const [numero, setNumero] = useState('');
  const [du, setDu] = useState('');
  const [au, setAu] = useState('');
  const [page, setPage] = useState(1);
  const [confirmation, setConfirmation] = useState(null);

  const { donnees, chargement, erreur, recharger } = useRequete(
    `historique-${statut}-${numero}-${du}-${au}-${page}`,
    () => panierApi.mesCommandes({ statut, numero, du, au, page, par_page: PAR_PAGE }),
  );
  const annulation = useAction((id) => commandesApi.annulerCommande(id));

  const commandes = donnees?.commandes ?? [];
  const pagination = donnees?.pagination;
  const resume = donnees?.resume;

  function filtrer(setter) {
    return (e) => {
      setter(e.target.value);
      setPage(1);
    };
  }

  async function annuler(id) {
    const resultat = await annulation.executer(id);
    setConfirmation(null);

    if (resultat) {
      recharger();
    }
  }

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-3xl font-bold text-souk-900">Mes commandes</h1>
        <p className="mt-1 text-sm text-encre-600">Suivez vos commandes et retrouvez tout votre historique d’achats.</p>
      </div>

      <BarreClient />

      {resume ? (
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          <Pastille libelle="Commandes" valeur={resume.total} />
          <Pastille libelle="En cours" valeur={resume.en_cours} ton="text-blue-700" />
          <Pastille libelle="Livrées" valeur={resume.livrees} ton="text-souk-700" />
          <Pastille libelle="Total dépensé" valeur={`${formaterMontant(resume.montant_total)} DH`} />
        </div>
      ) : null}

      <Carte titre="Historique">
        <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <label className="block">
            <span className={classesLibelle}>Statut</span>
            <select value={statut} onChange={filtrer(setStatut)} className={`${classesChampCompact} mt-1`}>
              {OPTIONS_STATUT.map(([cle, libelle]) => (
                <option key={cle} value={cle}>{libelle}</option>
              ))}
            </select>
          </label>
          <label className="block">
            <span className={classesLibelle}>N° de commande</span>
            <input type="number" min="1" value={numero} onChange={filtrer(setNumero)} className={`${classesChampCompact} mt-1`} />
          </label>
          <label className="block">
            <span className={classesLibelle}>Du</span>
            <input type="date" value={du} onChange={filtrer(setDu)} className={`${classesChampCompact} mt-1`} />
          </label>
          <label className="block">
            <span className={classesLibelle}>Au</span>
            <input type="date" value={au} min={du || undefined} onChange={filtrer(setAu)} className={`${classesChampCompact} mt-1`} />
          </label>
        </div>

        {erreur ? <Alerte>{erreur}</Alerte> : null}
        {annulation.erreur ? <Alerte>{annulation.erreur}</Alerte> : null}
        {chargement && !donnees ? <Chargement message="Chargement de vos commandes…" /> : null}
        {!chargement && commandes.length === 0 && !erreur ? (
          <EtatVide>
            Aucune commande à afficher. <Link to="/client/panier" className="font-semibold text-souk-700 underline">Faire un premier achat</Link>
          </EtatVide>
        ) : null}

        <ul className="divide-y divide-encre-100">
          {commandes.map((commande) => (
            <li key={commande.id} className="flex flex-wrap items-center justify-between gap-3 py-4">
              <div className="min-w-0">
                <p className="flex flex-wrap items-center gap-2 font-semibold text-souk-900">
                  Commande n° {commande.id}
                  <Badge ton={TON_STATUT_COMMANDE[commande.statut] ?? 'neutre'}>
                    {LIBELLES_STATUT_COMMANDE[commande.statut] ?? commande.statut}
                  </Badge>
                </p>
                <p className="mt-0.5 text-xs text-encre-500">
                  {formaterDateHeure(commande.created_at)} · {commande.lignes?.length ?? 0} produit(s) ·{' '}
                  {LIBELLES_MODE_LIVRAISON[commande.mode_livraison] ?? commande.mode_livraison} · Fournisseur #{commande.fournisseur_id}
                </p>
              </div>

              <div className="flex flex-wrap items-center gap-3">
                <span className="font-display text-lg font-extrabold text-souk-800">
                  {formaterMontant(commande.montant_total)} DH
                </span>
                <Link to={`/client/commandes/${commande.id}`} className={classesBoutonSecondaire}>
                  Détail
                </Link>
                {STATUTS_ANNULABLES_CLIENT.includes(commande.statut) ? (
                  confirmation === commande.id ? (
                    <span className="flex items-center gap-2">
                      <button type="button" disabled={annulation.enCours} onClick={() => annuler(commande.id)} className={classesBoutonDanger}>
                        Confirmer l’annulation
                      </button>
                      <button type="button" onClick={() => setConfirmation(null)} className={classesBoutonSecondaire}>
                        Non
                      </button>
                    </span>
                  ) : (
                    <button type="button" onClick={() => setConfirmation(commande.id)} className={classesBoutonDanger}>
                      Annuler
                    </button>
                  )
                ) : null}
              </div>
            </li>
          ))}
        </ul>

        {pagination && pagination.pages > 1 ? (
          <nav className="mt-4 flex items-center justify-between text-sm" aria-label="Pagination">
            <button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)} className={classesBoutonSecondaire}>
              ← Précédent
            </button>
            <span className="text-encre-600">
              Page {pagination.page} / {pagination.pages} · {pagination.total} commande(s)
            </span>
            <button type="button" disabled={page >= pagination.pages} onClick={() => setPage(page + 1)} className={classesBoutonSecondaire}>
              Suivant →
            </button>
          </nav>
        ) : null}
      </Carte>
    </div>
  );
}
