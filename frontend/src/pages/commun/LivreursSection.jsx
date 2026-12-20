import { useCallback, useState } from 'react';
import { Check, X } from 'lucide-react';
import { authApi } from '../../api/authApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import { useToast } from '../../context/ToastContext';
import { LIBELLES_VALIDATION, LIBELLES_VEHICULE, formaterDate } from '../../i18n/libelles';
import { TEXTES_LIVREURS, TEXTES_UI } from '../../i18n/textes';
import { Alerte, BadgeStatut, Button, Card, ChartCard, Modal, Select, Table, Textarea } from '../../components/ui';

const T = TEXTES_LIVREURS;
const nomDe = (livreur) => [livreur.utilisateur?.prenom, livreur.utilisateur?.nom].filter(Boolean).join(' ') || `#${livreur.id}`;

/** Validation des livreurs (GET/POST /auth/livreurs…), pour l'admin et le responsable. */
export function LivreursSection() {
  const { afficher } = useToast();
  const [statut, setStatut] = useState('en_attente');
  const [aRefuser, setARefuser] = useState(null);
  const [motif, setMotif] = useState('');
  const liste = useRequete(`livreurs-${statut}`, () => authApi.listerLivreurs(statut));
  const valider = useAction(authApi.validerLivreur);
  const refuser = useAction(authApi.refuserLivreur);
  const fermer = useCallback(() => setARefuser(null), []);

  async function validerLivreur(livreur) {
    if (await valider.executer(livreur.id)) {
      afficher(T.valide(nomDe(livreur)));
      liste.recharger();
    }
  }

  async function confirmerRefus(evenement) {
    evenement.preventDefault();

    if (await refuser.executer(aRefuser.id, motif.trim())) {
      afficher(T.refuse(nomDe(aRefuser)), 'info');
      setARefuser(null);
      setMotif('');
      liste.recharger();
    }
  }

  const filtre = (
    <div className="w-48">
      <Select
        libelle={T.filtre}
        value={statut}
        onChange={(e) => setStatut(e.target.value)}
        options={Object.entries(LIBELLES_VALIDATION).map(([valeur, libelle]) => ({ valeur, libelle }))}
      />
    </div>
  );

  if (liste.chargement || liste.erreur) {
    return <ChartCard titre={T.titre} chargement={liste.chargement} erreur={liste.erreur} onReessayer={liste.recharger} hauteur={220} actions={filtre} />;
  }

  return (
    <Card titre={T.titre} description={T.description} actions={filtre}>
      {valider.erreur ? <div className="mb-4"><Alerte>{valider.erreur}</Alerte></div> : null}
      <Table
        legende={T.titre}
        vide={T.vide}
        lignes={liste.donnees ?? []}
        colonnes={[
          { cle: 'livreur', libelle: T.colonnes.livreur, rendu: (l) => <span className="font-semibold text-encre-900">{nomDe(l)}</span> },
          { cle: 'telephone', libelle: T.colonnes.telephone, rendu: (l) => l.utilisateur?.telephone ?? '—' },
          { cle: 'vehicule', libelle: T.colonnes.vehicule, rendu: (l) => LIBELLES_VEHICULE[l.type_vehicule] ?? l.type_vehicule },
          { cle: 'zone', libelle: T.colonnes.zone, rendu: (l) => l.zone_livraison || '—' },
          { cle: 'inscrit', libelle: T.colonnes.inscrit, rendu: (l) => formaterDate(l.cree_le) },
          {
            cle: 'statut',
            libelle: T.colonnes.statut,
            rendu: (l) => (
              <div>
                <BadgeStatut statut={l.statut_validation} libelles={LIBELLES_VALIDATION} />
                {l.motif_refus ? <p className="mt-1 max-w-56 whitespace-normal text-xs text-encre-500">{l.motif_refus}</p> : null}
              </div>
            ),
          },
          {
            cle: 'actions',
            libelle: T.colonnes.actions,
            rendu: (l) =>
              l.statut_validation === 'en_attente' ? (
                <div className="flex gap-2">
                  <Button icone={Check} enCours={valider.enCours} onClick={() => void validerLivreur(l)} className="!px-3 !py-1.5">
                    {T.valider}
                  </Button>
                  <Button variante="danger" icone={X} onClick={() => setARefuser(l)} className="!px-3 !py-1.5">
                    {T.refuser}
                  </Button>
                </div>
              ) : (
                '—'
              ),
          },
        ]}
      />

      <Modal ouvert={Boolean(aRefuser)} titre={T.modaleTitre} description={T.modaleDescription} onFermer={fermer}>
        <form onSubmit={(e) => void confirmerRefus(e)} className="space-y-4">
          {refuser.erreur ? <Alerte>{refuser.erreur}</Alerte> : null}
          <Textarea libelle={T.motif} required maxLength={255} rows={3} value={motif} onChange={(e) => setMotif(e.target.value)} />
          <div className="flex justify-end gap-2">
            <Button variante="secondaire" onClick={fermer}>{TEXTES_UI.annuler}</Button>
            <Button type="submit" variante="danger" enCours={refuser.enCours}>{T.confirmerRefus}</Button>
          </div>
        </form>
      </Modal>
    </Card>
  );
}
