import { useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { messageErreur } from '../api/client';
import type {
  DonneesInscription,
  TypeFournisseur,
} from '../types/auth';
import { Alerte, Champ } from '../components/ui';
import { classesBoutonPrimaire, classesChamp } from '../styles/ui';
import { LIBELLES_TYPE_FOURNISSEUR } from '../i18n/libelles';

interface Formulaire {
  role: 'marchand' | 'fournisseur';
  nom: string;
  prenom: string;
  telephone: string;
  email: string;
  ville: string;
  adresse: string;
  motDePasse: string;
  confirmation: string;
  marcheId: string;
  typeFournisseur: TypeFournisseur;
  superficieHa: string;
  culturesPrincipales: string;
}

const INITIAL: Formulaire = {
  role: 'marchand',
  nom: '',
  prenom: '',
  telephone: '',
  email: '',
  ville: '',
  adresse: '',
  motDePasse: '',
  confirmation: '',
  marcheId: '1',
  typeFournisseur: 'ferme',
  superficieHa: '',
  culturesPrincipales: '',
};

export function RegisterPage() {
  const { inscription } = useAuth();
  const [formulaire, setFormulaire] = useState<Formulaire>(INITIAL);
  const [enCours, setEnCours] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);
  const [inscrit, setInscrit] = useState(false);

  function modifier<Champ extends keyof Formulaire>(
    champ: Champ,
    valeur: Formulaire[Champ],
  ) {
    setFormulaire((precedent) => ({ ...precedent, [champ]: valeur }));
  }

  async function soumettre(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();
    setErreur(null);

    if (formulaire.motDePasse !== formulaire.confirmation) {
      setErreur('La confirmation du mot de passe ne correspond pas.');
      return;
    }

    setEnCours(true);

    try {
      const donnees: DonneesInscription = {
        nom: formulaire.nom,
        prenom: formulaire.prenom || undefined,
        telephone: formulaire.telephone,
        email: formulaire.email || undefined,
        ville: formulaire.ville || undefined,
        adresse: formulaire.adresse || undefined,
        mot_de_passe: formulaire.motDePasse,
        mot_de_passe_confirmation: formulaire.confirmation,
        role: formulaire.role,
      };

      if (formulaire.role === 'marchand') {
        donnees.marche_id = formulaire.marcheId;
      } else {
        donnees.fournisseur = {
          type: formulaire.typeFournisseur,
          ville: formulaire.ville,
          adresse: formulaire.adresse || undefined,
          superficie_ha: formulaire.superficieHa || undefined,
          cultures_principales: formulaire.culturesPrincipales || undefined,
        };
      }

      await inscription(donnees);
      setInscrit(true);
    } catch (erreurInscription) {
      setErreur(messageErreur(erreurInscription));
    } finally {
      setEnCours(false);
    }
  }

  if (inscrit) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-souk-50 px-4 py-10">
        <div className="w-full max-w-md rounded-xl border border-encre-200 bg-white p-6 shadow-sm">
          <h1 className="text-lg font-semibold text-encre-900">
            Compte créé
          </h1>
          <p className="mt-2 text-sm text-encre-600">
            {formulaire.role === 'fournisseur'
              ? 'Votre dossier fournisseur a été transmis. Il doit être validé par un administrateur avant de publier des offres.'
              : 'Votre compte marchand est actif. Vous pouvez vous connecter.'}
          </p>
          <Link
            to="/login"
            className={`mt-5 w-full ${classesBoutonPrimaire}`}
          >
            Aller à la connexion
          </Link>
        </div>
      </div>
    );
  }

  return (
    <div className="flex min-h-screen items-center justify-center bg-souk-50 px-4 py-10">
      <form
        onSubmit={(evenement) => void soumettre(evenement)}
        className="w-full max-w-2xl space-y-4 rounded-xl border border-encre-200 bg-white p-6 shadow-sm"
      >
        <div>
          <h1 className="text-lg font-semibold text-encre-900">
            Créer un compte
          </h1>
          <p className="mt-1 text-sm text-encre-600">
            Marchands et fournisseurs. Les comptes responsables sont créés par
            un administrateur.
          </p>
        </div>

        {erreur ? <Alerte>{erreur}</Alerte> : null}

        <div className="grid gap-4 sm:grid-cols-2">
          <Champ libelle="Type de compte">
            <select
              value={formulaire.role}
              onChange={(evenement) =>
                modifier('role', evenement.target.value as Formulaire['role'])
              }
              className={classesChamp}
            >
              <option value="marchand">Marchand</option>
              <option value="fournisseur">Fournisseur</option>
            </select>
          </Champ>

          <Champ libelle="Téléphone">
            <input
              required
              value={formulaire.telephone}
              onChange={(evenement) => modifier('telephone', evenement.target.value)}
              className={classesChamp}
            />
          </Champ>

          <Champ libelle="Nom">
            <input
              required
              value={formulaire.nom}
              onChange={(evenement) => modifier('nom', evenement.target.value)}
              className={classesChamp}
            />
          </Champ>

          <Champ libelle="Prénom">
            <input
              value={formulaire.prenom}
              onChange={(evenement) => modifier('prenom', evenement.target.value)}
              className={classesChamp}
            />
          </Champ>

          <Champ libelle="Email">
            <input
              type="email"
              value={formulaire.email}
              onChange={(evenement) => modifier('email', evenement.target.value)}
              className={classesChamp}
            />
          </Champ>

          <Champ libelle="Ville">
            <input
              required={formulaire.role === 'fournisseur'}
              value={formulaire.ville}
              onChange={(evenement) => modifier('ville', evenement.target.value)}
              className={classesChamp}
            />
          </Champ>

          <Champ libelle="Adresse">
            <input
              value={formulaire.adresse}
              onChange={(evenement) => modifier('adresse', evenement.target.value)}
              className={classesChamp}
            />
          </Champ>

          {formulaire.role === 'marchand' ? (
            <Champ
              libelle="Identifiant du marché"
              aide="Le marché 1 est le marché de démonstration."
            >
              <input
                type="number"
                min={1}
                required
                value={formulaire.marcheId}
                onChange={(evenement) => modifier('marcheId', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
          ) : (
            <Champ libelle="Type de fournisseur">
              <select
                value={formulaire.typeFournisseur}
                onChange={(evenement) =>
                  modifier(
                    'typeFournisseur',
                    evenement.target.value as TypeFournisseur,
                  )
                }
                className={classesChamp}
              >
                {Object.entries(LIBELLES_TYPE_FOURNISSEUR).map(([valeur, libelle]) => (
                  <option key={valeur} value={valeur}>
                    {libelle}
                  </option>
                ))}
              </select>
            </Champ>
          )}

          {formulaire.role === 'fournisseur' ? (
            <>
              <Champ libelle="Superficie (ha)">
                <input
                  type="number"
                  min={0}
                  step="0.01"
                  value={formulaire.superficieHa}
                  onChange={(evenement) => modifier('superficieHa', evenement.target.value)}
                  className={classesChamp}
                />
              </Champ>
              <Champ libelle="Cultures principales">
                <input
                  value={formulaire.culturesPrincipales}
                  onChange={(evenement) =>
                    modifier('culturesPrincipales', evenement.target.value)
                  }
                  className={classesChamp}
                  placeholder="Tomate, courgette…"
                />
              </Champ>
            </>
          ) : null}

          <Champ libelle="Mot de passe">
            <input
              type="password"
              required
              minLength={8}
              value={formulaire.motDePasse}
              onChange={(evenement) => modifier('motDePasse', evenement.target.value)}
              className={classesChamp}
            />
          </Champ>

          <Champ libelle="Confirmation du mot de passe">
            <input
              type="password"
              required
              minLength={8}
              value={formulaire.confirmation}
              onChange={(evenement) => modifier('confirmation', evenement.target.value)}
              className={classesChamp}
            />
          </Champ>
        </div>

        {formulaire.role === 'fournisseur' ? (
          <p className="text-xs text-encre-500">
            Un compte fournisseur est créé « en attente » : un administrateur
            doit valider le dossier avant la publication des offres.
          </p>
        ) : null}

        <button
          type="submit"
          disabled={enCours}
          className={`w-full ${classesBoutonPrimaire}`}
        >
          {enCours ? 'Envoi…' : 'Créer mon compte'}
        </button>

        <p className="text-center text-sm text-encre-600">
          Déjà inscrit ?{' '}
          <Link to="/login" className="font-medium text-souk-700 hover:underline">
            Se connecter
          </Link>
        </p>

      </form>
    </div>
  );
}
