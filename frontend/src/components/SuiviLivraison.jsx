import { Alerte, Badge, Table } from './ui';
import {
  LIBELLES_ACTEUR_LIVRAISON,
  LIBELLES_STATUT_LIVRAISON,
  formaterDateHeure,
  formaterKg,
  formaterMontant,
  montantLigne,
} from '../i18n/libelles';
import { TEXTES_DETAIL_LIVRAISON } from '../i18n/textes';

const T = TEXTES_DETAIL_LIVRAISON;

const TON_STATUT = {
  a_affecter: 'alerte',
  acceptee: 'info',
  en_cours: 'info',
  livree: 'succes',
  echec: 'danger',
  annulee: 'neutre',
};

export function BadgeStatutLivraison({ statut }) {
  return <Badge ton={TON_STATUT[statut] ?? 'neutre'}>{LIBELLES_STATUT_LIVRAISON[statut] ?? statut}</Badge>;
}

/**
 * Détail d'une mission : lignes de la commande et historique des statuts,
 * tels que renvoyés par le service livraison. Composant de présentation pur.
 */
export function SuiviLivraison({ livraison }) {
  if (!livraison) {
    return null;
  }

  const lignes = livraison.lignes ?? livraison.lignes_json ?? [];
  const historique = livraison.historique ?? [];

  return (
    <div className="space-y-5">
      {livraison.motif_echec ? <Alerte ton="danger">{T.motifEchec(livraison.motif_echec)}</Alerte> : null}

      <div>
        <h3 className="mb-2 text-sm font-semibold text-encre-900">{T.lignes}</h3>
        <Table
          legende={T.legende}
          vide={T.aucuneLigne}
          lignes={lignes.map((ligne, index) => ({ ...ligne, cle: ligne.id ?? `${ligne.produit_id ?? 'ligne'}-${index}` }))}
          cleLigne={(ligne) => ligne.cle}
          colonnes={[
            { cle: 'produit', libelle: T.produit, rendu: (ligne) => ligne.produit_nom ?? T.produitInconnu(ligne.produit_id) },
            { cle: 'quantite', libelle: T.quantite, alignement: 'droite', rendu: (ligne) => `${formaterKg(ligne.quantite_kg)} kg` },
            { cle: 'prix', libelle: T.prix, alignement: 'droite', rendu: (ligne) => `${formaterMontant(ligne.prix_kg ?? ligne.prix_vente_kg)} DH` },
            {
              cle: 'montant',
              libelle: T.montant,
              alignement: 'droite',
              rendu: (ligne) => `${formaterMontant(ligne.montant ?? montantLigne(ligne.quantite_kg, ligne.prix_kg ?? ligne.prix_vente_kg))} DH`,
            },
          ]}
        />
      </div>

      <div>
        <h3 className="mb-2 text-sm font-semibold text-encre-900">{T.historique}</h3>
        {historique.length === 0 ? (
          <p className="text-sm text-encre-600">{T.aucunHistorique}</p>
        ) : (
          <ol className="space-y-2">
            {historique.map((entree) => (
              <li key={entree.id} className="rounded-xl border border-encre-200/70 bg-white p-3 text-sm">
                <div className="flex flex-wrap items-center gap-2">
                  <BadgeStatutLivraison statut={entree.nouveau_statut} />
                  <span className="text-xs text-encre-500">{formaterDateHeure(entree.created_at)}</span>
                  {entree.acteur_role ? (
                    <span className="text-xs text-encre-500">· {LIBELLES_ACTEUR_LIVRAISON[entree.acteur_role] ?? entree.acteur_role}</span>
                  ) : null}
                </div>
                {entree.commentaire ? <p className="mt-1 text-encre-700">{entree.commentaire}</p> : null}
              </li>
            ))}
          </ol>
        )}
      </div>
    </div>
  );
}
