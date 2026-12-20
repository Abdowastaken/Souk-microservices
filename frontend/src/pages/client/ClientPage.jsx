import { useState } from 'react';
import { useParams } from 'react-router-dom';
import { KeyRound, Save, ShieldCheck, ShieldOff } from 'lucide-react';
import { authApi } from '../../api/authApi';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import { useFormulaireApi } from '../../hooks/useFormulaireApi';
import { useSection } from '../../hooks/useSection';
import {
  LIBELLES_CANAL_DECOUVERTE,
  LIBELLES_MODE_RECEPTION,
  LIBELLES_SEXE,
  formaterDate,
  formaterDateHeure,
} from '../../i18n/libelles';
import { TEXTES_CLIENT, TITRES_ESPACE } from '../../i18n/textes';
import { Alerte, Badge, Button, Card, EnTetePage, Input, Select } from '../../components/ui';
import { CatalogueStocks, FicheProduitStocks } from '../../components/catalogue/CatalogueStocks';
import { BarreClient } from './BarreClient';
import { DetailCommandeClientPage } from './DetailCommandeClientPage';
import { HistoriqueCommandesPage } from './HistoriqueCommandesPage';
import { PanierPage } from './PanierPage';
import { ValidationCommandePage } from './ValidationCommandePage';

const T = TEXTES_CLIENT;
const options = (libelles) => Object.entries(libelles).map(([valeur, libelle]) => ({ valeur, libelle }));

const SECTIONS_ACHAT = ['achats', 'panier', 'commandes'];

/** Contenu d'achat : catalogue des marchands, panier (et sa validation), commandes. */
function SectionAchat({ section, id }) {
  if (section === 'achats') {
    return id ? (
      <FicheProduitStocks produitId={id} lienRetour="/client" />
    ) : (
      <CatalogueStocks lienProduit={(produitId) => `/client/achats/${produitId}`} />
    );
  }

  if (section === 'panier') {
    return id === 'validation' ? <ValidationCommandePage /> : <PanierPage />;
  }

  return id ? <DetailCommandeClientPage key={id} id={id} /> : <HistoriqueCommandesPage />;
}

/**
 * Espace client : achats chez les marchands (catalogue, panier, commandes)
 * puis profil (PUT /auth/moi/profil), mot de passe et consentement.
 */
export function ClientPage() {
  const section = useSection('client');
  const { id } = useParams();
  const { utilisateur } = useAuth();
  const [titre, description] = TITRES_ESPACE.client;

  return (
    <div className="space-y-6">
      <EnTetePage titre={titre} description={description} />
      {!utilisateur.client ? <Alerte>{T.profilAbsent}</Alerte> : null}
      {SECTIONS_ACHAT.includes(section) ? (
        <>
          <BarreClient />
          <SectionAchat section={section} id={id} />
        </>
      ) : null}
      {section === 'profil' ? <ProfilSection utilisateur={utilisateur} /> : null}
      {section === 'securite' ? <MotDePasseSection /> : null}
      {section === 'donnees' && utilisateur.client ? <ConsentementSection client={utilisateur.client} /> : null}
    </div>
  );
}

function Information({ libelle, valeur }) {
  return (
    <div>
      <dt className="text-xs font-medium uppercase tracking-wide text-encre-500">{libelle}</dt>
      <dd className="mt-0.5 font-medium text-encre-900">{valeur || '—'}</dd>
    </div>
  );
}

function ProfilSection({ utilisateur }) {
  const { rafraichirProfil } = useAuth();
  const { afficher } = useToast();
  const client = utilisateur.client ?? {};
  const [valeurs, setValeurs] = useState({
    telephone: utilisateur.telephone ?? '',
    email: utilisateur.email ?? '',
    adresse: utilisateur.adresse ?? '',
    ville: utilisateur.ville ?? '',
    quartier: client.quartier ?? '',
    profession: client.profession ?? '',
    taille_foyer: client.taille_foyer ?? '',
    mode_reception_prefere: client.mode_reception_prefere ?? '',
    canal_decouverte: client.canal_decouverte ?? '',
  });
  const envoi = useFormulaireApi(authApi.modifierProfil);
  const changer = (champ) => (evenement) => setValeurs((v) => ({ ...v, [champ]: evenement.target.value }));

  async function soumettre(evenement) {
    evenement.preventDefault();

    const resultat = await envoi.executer({
      telephone: valeurs.telephone.trim(),
      email: valeurs.email.trim() || null,
      adresse: valeurs.adresse.trim(),
      ville: valeurs.ville.trim(),
      client: {
        quartier: valeurs.quartier.trim(),
        profession: valeurs.profession.trim() || null,
        taille_foyer: valeurs.taille_foyer === '' ? null : Number(valeurs.taille_foyer),
        mode_reception_prefere: valeurs.mode_reception_prefere,
        canal_decouverte: valeurs.canal_decouverte,
      },
    });

    if (resultat) {
      await rafraichirProfil();
      afficher(T.profilModifie);
    }
  }

  const e = envoi.erreurs;

  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_2fr]">
      <Card titre={T.identite} description={T.identiteDescription}>
        <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-1">
          <Information libelle={T.champs.nom} valeur={utilisateur.nom} />
          <Information libelle={T.champs.prenom} valeur={utilisateur.prenom} />
          <Information libelle={T.champs.dateNaissance} valeur={formaterDate(utilisateur.date_naissance)} />
          <Information libelle={T.champs.sexe} valeur={LIBELLES_SEXE[utilisateur.sexe]} />
          <Information libelle={T.champs.cin} valeur={T.cinMasque} />
        </dl>
      </Card>

      <Card titre={T.coordonnees} description={T.coordonneesDescription}>
        <form onSubmit={(ev) => void soumettre(ev)} className="space-y-5" noValidate>
          {envoi.erreur ? <Alerte>{envoi.erreur}</Alerte> : null}
          <div className="grid gap-4 sm:grid-cols-2">
            <Input libelle={T.champs.telephone} required type="tel" autoComplete="tel" value={valeurs.telephone} onChange={changer('telephone')} erreur={e.telephone} />
            <Input libelle={T.champs.email} type="email" autoComplete="email" value={valeurs.email} onChange={changer('email')} erreur={e.email} aide={T.emailAide} />
            <div className="sm:col-span-2">
              <Input libelle={T.champs.adresse} required autoComplete="street-address" value={valeurs.adresse} onChange={changer('adresse')} erreur={e.adresse} />
            </div>
            <Input libelle={T.champs.ville} required autoComplete="address-level2" value={valeurs.ville} onChange={changer('ville')} erreur={e.ville} />
            <Input libelle={T.champs.quartier} required value={valeurs.quartier} onChange={changer('quartier')} erreur={e['client.quartier']} />
            <Input libelle={T.champs.profession} value={valeurs.profession} onChange={changer('profession')} erreur={e['client.profession']} />
            <Input
              libelle={T.champs.tailleFoyer}
              type="number"
              min={1}
              max={30}
              value={valeurs.taille_foyer}
              onChange={changer('taille_foyer')}
              erreur={e['client.taille_foyer']}
              aide={T.tailleFoyerAide}
            />
            <Select
              libelle={T.champs.modeReception}
              required
              value={valeurs.mode_reception_prefere}
              onChange={changer('mode_reception_prefere')}
              options={options(LIBELLES_MODE_RECEPTION)}
              erreur={e['client.mode_reception_prefere']}
            />
            <Select
              libelle={T.champs.canal}
              required
              value={valeurs.canal_decouverte}
              onChange={changer('canal_decouverte')}
              options={options(LIBELLES_CANAL_DECOUVERTE)}
              erreur={e['client.canal_decouverte']}
            />
          </div>
          <div className="flex justify-end">
            <Button type="submit" icone={Save} enCours={envoi.enCours}>{T.enregistrer}</Button>
          </div>
        </form>
      </Card>
    </div>
  );
}

function MotDePasseSection() {
  const { afficher } = useToast();
  const vierge = { ancien_mot_de_passe: '', mot_de_passe: '', mot_de_passe_confirmation: '' };
  const [valeurs, setValeurs] = useState(vierge);
  const envoi = useFormulaireApi(authApi.changerMotDePasse);
  const changer = (champ) => (evenement) => setValeurs((v) => ({ ...v, [champ]: evenement.target.value }));

  async function soumettre(evenement) {
    evenement.preventDefault();

    if (await envoi.executer(valeurs)) {
      setValeurs(vierge);
      afficher(T.motDePasseModifie);
    }
  }

  return (
    <Card titre={T.motDePasse} description={T.motDePasseDescription} className="max-w-xl">
      <form onSubmit={(ev) => void soumettre(ev)} className="space-y-4">
        {envoi.erreur ? <Alerte>{envoi.erreur}</Alerte> : null}
        <Input libelle={T.ancienMotDePasse} type="password" required autoComplete="current-password" value={valeurs.ancien_mot_de_passe} onChange={changer('ancien_mot_de_passe')} erreur={envoi.erreurs.ancien_mot_de_passe} />
        <Input libelle={T.nouveauMotDePasse} type="password" required minLength={8} autoComplete="new-password" value={valeurs.mot_de_passe} onChange={changer('mot_de_passe')} erreur={envoi.erreurs.mot_de_passe} />
        <Input libelle={T.confirmation} type="password" required minLength={8} autoComplete="new-password" value={valeurs.mot_de_passe_confirmation} onChange={changer('mot_de_passe_confirmation')} />
        <div className="flex justify-end">
          <Button type="submit" icone={KeyRound} enCours={envoi.enCours}>{T.changer}</Button>
        </div>
      </form>
    </Card>
  );
}

function ConsentementSection({ client }) {
  const { rafraichirProfil } = useAuth();
  const { afficher } = useToast();
  const envoi = useFormulaireApi(authApi.modifierConsentement);
  const actif = client.consentement_donnees;

  async function basculer() {
    if (await envoi.executer(!actif)) {
      await rafraichirProfil();
      afficher(T.consentementMisAJour);
    }
  }

  return (
    <Card titre={T.donnees} description={T.donneesDescription} className="max-w-2xl">
      <div className="space-y-4">
        {envoi.erreur ? <Alerte>{envoi.erreur}</Alerte> : null}
        <div className={`flex items-start gap-3 rounded-xl p-4 ${actif ? 'bg-souk-50' : 'bg-encre-50'}`}>
          {actif ? (
            <ShieldCheck aria-hidden="true" className="mt-0.5 h-5 w-5 text-souk-700" />
          ) : (
            <ShieldOff aria-hidden="true" className="mt-0.5 h-5 w-5 text-encre-600" />
          )}
          <div>
            <Badge ton={actif ? 'succes' : 'neutre'}>{actif ? T.badgeActif : T.badgeInactif}</Badge>
            <p className="mt-2 text-sm text-encre-800">{actif ? T.consentementActif : T.consentementRetire}</p>
            <p className="mt-1 text-xs text-encre-500">{T.depuis(formaterDateHeure(client.date_consentement))}</p>
          </div>
        </div>
        <div className="flex justify-end">
          <Button variante={actif ? 'danger' : 'primaire'} icone={actif ? ShieldOff : ShieldCheck} enCours={envoi.enCours} onClick={() => void basculer()}>
            {actif ? T.retirer : T.donner}
          </Button>
        </div>
      </div>
    </Card>
  );
}
