import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { Bike, CheckCircle2, Clock3, Store, Truck, UserPlus, UserRound } from 'lucide-react';
import { authApi } from '../api/authApi';
import { marcheApi } from '../api/marcheApi';
import { ROLES_INSCRIPTION } from '../config/acces';
import { useFormulaireApi } from '../hooks/useFormulaireApi';
import { useRequete } from '../hooks/useRequete';
import {
  LIBELLES_CANAL_DECOUVERTE,
  LIBELLES_MODE_RECEPTION,
  LIBELLES_ROLE,
  LIBELLES_SEXE,
  LIBELLES_TYPE_FOURNISSEUR,
  LIBELLES_VEHICULE,
  dateDuJour,
} from '../i18n/libelles';
import { TEXTES_AUTH } from '../i18n/textes';
import { AuthShell } from '../components/AuthShell';
import { Alerte, Button, Input, Select } from '../components/ui';
import { classesBoutonPrimaire } from '../styles/ui';

const T = TEXTES_AUTH.inscription;
const C = T.champs;
const ICONES_ROLE = { marchand: Store, fournisseur: Truck, client: UserRound, livreur: Bike };
const options = (libelles) => Object.entries(libelles).map(([valeur, libelle]) => ({ valeur, libelle }));

const INITIAL = {
  nom: '', prenom: '', telephone: '', email: '', motDePasse: '', confirmation: '',
  dateNaissance: '', sexe: '', cin: '', adresse: '', ville: '',
  marcheId: '',
  typeFournisseur: 'ferme', villeFournisseur: '', adresseFournisseur: '', superficieHa: '', culturesPrincipales: '',
  quartier: '', profession: '', tailleFoyer: '', modeReception: '', canal: '', consentement: false,
  vehicule: '', zone: '',
};

const vide = (valeur) => (typeof valeur === 'string' && valeur.trim() === '' ? undefined : valeur);

/** Corps attendu par POST /auth/inscription (InscriptionRequest côté auth-users). */
function corpsInscription(role, f) {
  const corps = {
    role,
    nom: f.nom.trim(),
    prenom: vide(f.prenom),
    telephone: f.telephone.trim(),
    email: vide(f.email),
    adresse: vide(f.adresse),
    ville: vide(f.ville),
    mot_de_passe: f.motDePasse,
    mot_de_passe_confirmation: f.confirmation,
  };

  if (role === 'marchand' || role === 'livreur') {
    corps.marche_id = f.marcheId ? Number(f.marcheId) : undefined;
  }
  if (role === 'fournisseur') {
    corps.fournisseur = {
      type: f.typeFournisseur,
      ville: f.villeFournisseur.trim(),
      adresse: vide(f.adresseFournisseur),
      superficie_ha: vide(f.superficieHa),
      cultures_principales: vide(f.culturesPrincipales),
    };
  }
  if (role === 'client') {
    Object.assign(corps, { date_naissance: vide(f.dateNaissance), sexe: vide(f.sexe), cin: vide(f.cin) });
    corps.client = {
      quartier: f.quartier.trim(),
      profession: vide(f.profession),
      taille_foyer: f.tailleFoyer === '' ? undefined : Number(f.tailleFoyer),
      mode_reception_prefere: vide(f.modeReception),
      canal_decouverte: vide(f.canal),
      consentement_donnees: f.consentement,
    };
  }
  if (role === 'livreur') {
    corps.livreur = { type_vehicule: vide(f.vehicule), zone_livraison: vide(f.zone) };
  }

  return corps;
}

function Bloc({ titre, aide, children }) {
  return (
    <fieldset className="space-y-4 border-t border-encre-100 pt-5 first:border-t-0 first:pt-0">
      <legend className="font-display text-lg font-semibold text-encre-900">{titre}</legend>
      {aide ? <p className="-mt-2 text-sm text-encre-600">{aide}</p> : null}
      {children}
    </fieldset>
  );
}

export function RegisterPage() {
  const [parametres] = useSearchParams();
  const roleInitial = ROLES_INSCRIPTION.includes(parametres.get('role')) ? parametres.get('role') : 'marchand';
  const [role, setRole] = useState(roleInitial);
  const [f, setF] = useState(INITIAL);
  const [erreurLocale, setErreurLocale] = useState(null);
  const [inscrit, setInscrit] = useState(null);
  const envoi = useFormulaireApi(authApi.inscription);
  const marches = useRequete('marches-publics', () => marcheApi.listerMarchesPublics());
  const e = envoi.erreurs;

  const champ = (cle) => ({
    value: f[cle],
    onChange: (evenement) => setF((precedent) => ({ ...precedent, [cle]: evenement.target.value })),
  });

  async function soumettre(evenement) {
    evenement.preventDefault();
    setErreurLocale(null);

    if (f.motDePasse !== f.confirmation) {
      setErreurLocale(T.confirmationDifferente);
      return;
    }

    if (await envoi.executer(corpsInscription(role, f))) {
      setInscrit(role);
      window.scrollTo({ top: 0 });
    }
  }

  if (inscrit) {
    const enAttente = inscrit === 'livreur' || inscrit === 'fournisseur';
    const Icone = enAttente ? Clock3 : CheckCircle2;

    return (
      <AuthShell>
        <div className="rounded-2xl border border-encre-200/70 bg-white p-6 shadow-carte sm:p-8" role="status">
          <span className={`flex h-12 w-12 items-center justify-center rounded-2xl ${enAttente ? 'bg-safran-50 text-safran-800' : 'bg-souk-50 text-souk-700'}`}>
            <Icone aria-hidden="true" className="h-6 w-6" />
          </span>
          <h1 className="mt-4 font-display text-2xl font-semibold">{enAttente ? T.succes.attente : T.succes.titre}</h1>
          <p className="mt-2 text-encre-700">{T.succes[inscrit]}</p>
          <Link to="/login" className={`mt-6 w-full ${classesBoutonPrimaire}`}>{T.succes.connexion}</Link>
        </div>
      </AuthShell>
    );
  }

  const listeMarches = (marches.donnees ?? []).map((m) => ({ valeur: String(m.id), libelle: m.ville ? `${m.nom} · ${m.ville}` : m.nom }));
  const champMarche = (
    <Select
      libelle={C.marche}
      required
      placeholder={marches.chargement ? T.chargementMarches : T.choisir}
      options={listeMarches}
      disabled={marches.chargement}
      erreur={e.marche_id ?? (!marches.chargement && !listeMarches.length ? T.aucunMarche : marches.erreur)}
      {...champ('marcheId')}
    />
  );
  const estClient = role === 'client';
  const messageGlobal = erreurLocale ?? (envoi.erreur ? (Object.keys(e).length ? `${envoi.erreur} ${T.corriger}` : envoi.erreur) : null);

  return (
    <AuthShell large>
      <h1 className="font-display text-3xl font-semibold sm:text-4xl">{T.titre}</h1>
      <p className="mt-1.5 text-encre-600">{T.description}</p>

      <form
        onSubmit={(evenement) => void soumettre(evenement)}
        noValidate
        className="mt-6 space-y-6 rounded-2xl border border-encre-200/70 bg-white p-5 shadow-carte sm:p-8"
      >
        {messageGlobal ? <Alerte>{messageGlobal}</Alerte> : null}

        <fieldset>
          <legend className="mb-3 text-sm font-medium text-encre-700">{T.role}</legend>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {ROLES_INSCRIPTION.map((cle) => {
              const Icone = ICONES_ROLE[cle];
              const actif = role === cle;

              return (
                <label
                  key={cle}
                  className={`relative flex cursor-pointer flex-col gap-1 rounded-xl border p-3 transition focus-within:ring-4 focus-within:ring-souk-100 ${
                    actif ? 'border-souk-600 bg-souk-50 shadow-sm' : 'border-encre-200 hover:border-encre-300 hover:bg-encre-50'
                  }`}
                >
                  <input type="radio" name="role" value={cle} checked={actif} onChange={() => setRole(cle)} className="sr-only" />
                  <Icone aria-hidden="true" className={`h-5 w-5 ${actif ? 'text-souk-700' : 'text-encre-500'}`} />
                  <span className="text-sm font-semibold text-encre-900">{LIBELLES_ROLE[cle]}</span>
                  <span className="text-xs leading-snug text-encre-600">{T.roles[cle]}</span>
                </label>
              );
            })}
          </div>
        </fieldset>

        <Bloc titre={T.compte}>
          <div className="grid gap-4 sm:grid-cols-2">
            <Input libelle={C.nom} required autoComplete="family-name" erreur={e.nom} {...champ('nom')} />
            <Input libelle={C.prenom} required={estClient} autoComplete="given-name" erreur={e.prenom} {...champ('prenom')} />
            <Input libelle={C.telephone} required type="tel" autoComplete="tel" erreur={e.telephone} {...champ('telephone')} />
            <Input libelle={C.email} type="email" autoComplete="email" aide={T.emailAide} erreur={e.email} {...champ('email')} />
            <Input libelle={C.motDePasse} required type="password" minLength={8} autoComplete="new-password" aide={T.motDePasseAide} erreur={e.mot_de_passe} {...champ('motDePasse')} />
            <Input libelle={C.confirmation} required type="password" minLength={8} autoComplete="new-password" {...champ('confirmation')} />
          </div>
        </Bloc>

        {estClient ? (
          <>
            <Bloc titre={T.personnel} aide={T.personnelAide}>
              <div className="grid gap-4 sm:grid-cols-2">
                <Input libelle={C.dateNaissance} required type="date" max={dateDuJour()} erreur={e.date_naissance} {...champ('dateNaissance')} />
                <Select libelle={C.sexe} required placeholder={T.choisir} options={options(LIBELLES_SEXE)} erreur={e.sexe} {...champ('sexe')} />
                <Input libelle={C.cin} required maxLength={20} autoComplete="off" aide={T.cinAide} erreur={e.cin} {...champ('cin')} />
                <Input libelle={C.ville} required autoComplete="address-level2" erreur={e.ville} {...champ('ville')} />
                <div className="sm:col-span-2">
                  <Input libelle={C.adresse} required autoComplete="street-address" erreur={e.adresse} {...champ('adresse')} />
                </div>
                <Input libelle={C.quartier} required erreur={e['client.quartier']} {...champ('quartier')} />
                <Input libelle={C.profession} erreur={e['client.profession']} {...champ('profession')} />
              </div>
            </Bloc>
            <Bloc titre={T.profilClient}>
              <div className="grid gap-4 sm:grid-cols-2">
                <Input libelle={C.tailleFoyer} type="number" min={1} max={30} erreur={e['client.taille_foyer']} {...champ('tailleFoyer')} />
                <Select libelle={C.modeReception} required placeholder={T.choisir} options={options(LIBELLES_MODE_RECEPTION)} erreur={e['client.mode_reception_prefere']} {...champ('modeReception')} />
                <div className="sm:col-span-2">
                  <Select libelle={C.canal} required placeholder={T.choisir} options={options(LIBELLES_CANAL_DECOUVERTE)} erreur={e['client.canal_decouverte']} {...champ('canal')} />
                </div>
              </div>
              <div className={`rounded-xl border p-4 ${e['client.consentement_donnees'] ? 'border-tomate-200 bg-tomate-50' : 'border-encre-200 bg-creme'}`}>
                <label className="flex cursor-pointer items-start gap-3">
                  <input
                    type="checkbox"
                    required
                    checked={f.consentement}
                    onChange={(ev) => setF((p) => ({ ...p, consentement: ev.target.checked }))}
                    aria-invalid={e['client.consentement_donnees'] ? true : undefined}
                    aria-describedby="aide-consentement"
                    className="mt-0.5 h-5 w-5 shrink-0 rounded border-encre-300 accent-souk-600"
                  />
                  <span className="text-sm text-encre-800">
                    {T.consentement} <span className="text-tomate-600">*</span>
                  </span>
                </label>
                <p id="aide-consentement" className={`mt-2 pl-8 text-xs ${e['client.consentement_donnees'] ? 'font-medium text-tomate-700' : 'text-encre-500'}`}>
                  {e['client.consentement_donnees'] ?? T.consentementAide}
                </p>
              </div>
            </Bloc>
          </>
        ) : null}

        {role === 'marchand' ? (
          <Bloc titre={T.rattachement}>
            {champMarche}
            <div className="grid gap-4 sm:grid-cols-2">
              <Input libelle={C.ville} autoComplete="address-level2" erreur={e.ville} {...champ('ville')} />
              <Input libelle={C.adresse} autoComplete="street-address" erreur={e.adresse} {...champ('adresse')} />
            </div>
          </Bloc>
        ) : null}

        {role === 'fournisseur' ? (
          <Bloc titre={T.exploitation}>
            <div className="grid gap-4 sm:grid-cols-2">
              <Select libelle={C.typeFournisseur} required options={options(LIBELLES_TYPE_FOURNISSEUR)} erreur={e['fournisseur.type']} {...champ('typeFournisseur')} />
              <Input libelle={C.villeFournisseur} required erreur={e['fournisseur.ville']} {...champ('villeFournisseur')} />
              <Input libelle={C.adresseFournisseur} erreur={e['fournisseur.adresse']} {...champ('adresseFournisseur')} />
              <Input libelle={C.superficie} type="number" min={0} step="0.01" erreur={e['fournisseur.superficie_ha']} {...champ('superficieHa')} />
              <div className="sm:col-span-2">
                <Input libelle={C.cultures} maxLength={255} erreur={e['fournisseur.cultures_principales']} {...champ('culturesPrincipales')} />
              </div>
            </div>
          </Bloc>
        ) : null}

        {role === 'livreur' ? (
          <Bloc titre={T.livraison}>
            {champMarche}
            <fieldset>
              <legend className="text-sm font-medium text-encre-700">
                {C.vehicule} <span className="text-tomate-600">*</span>
              </legend>
              <div className="mt-2 grid grid-cols-2 gap-3">
                {Object.entries(LIBELLES_VEHICULE).map(([cle, libelle]) => (
                  <label
                    key={cle}
                    className={`flex cursor-pointer items-center gap-2 rounded-xl border px-4 py-3 text-sm font-semibold transition focus-within:ring-4 focus-within:ring-souk-100 ${
                      f.vehicule === cle ? 'border-souk-600 bg-souk-50 text-souk-800' : 'border-encre-200 text-encre-700 hover:bg-encre-50'
                    }`}
                  >
                    <input type="radio" name="vehicule" value={cle} checked={f.vehicule === cle} onChange={champ('vehicule').onChange} className="accent-souk-600" />
                    {libelle}
                  </label>
                ))}
              </div>
              {e['livreur.type_vehicule'] ? <p className="mt-1.5 text-xs font-medium text-tomate-700">{e['livreur.type_vehicule']}</p> : null}
            </fieldset>
            <Input libelle={C.zone} maxLength={150} aide={T.zoneAide} erreur={e['livreur.zone_livraison']} {...champ('zone')} />
            <Alerte ton="alerte">{T.succes.livreur}</Alerte>
          </Bloc>
        ) : null}

        <Button type="submit" icone={UserPlus} enCours={envoi.enCours} className="w-full py-3">
          {envoi.enCours ? T.enCours : T.bouton}
        </Button>
        <p className="text-center text-sm text-encre-600">
          {T.dejaInscrit}{' '}
          <Link to="/login" className="font-semibold text-souk-700 hover:underline">{T.seConnecter}</Link>
        </p>
      </form>
    </AuthShell>
  );
}
