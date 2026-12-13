import { useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { messageErreur } from '../api/client';
import { accueilPourRole } from '../config/acces';
import { useAuth } from '../context/AuthContext';
import { Alerte, Champ } from '../components/ui';
import { AuthShell } from '../components/AuthShell';
import { classesBoutonPrimaire, classesChamp } from '../styles/ui';

export function LoginPage() {
  const { utilisateur, connexion } = useAuth();
  const navigate = useNavigate();
  const [identifiant, setIdentifiant] = useState('');
  const [motDePasse, setMotDePasse] = useState('');
  const [enCours, setEnCours] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);

  useEffect(() => {
    if (utilisateur) {
      navigate(accueilPourRole(utilisateur.role), { replace: true });
    }
  }, [utilisateur, navigate]);

  async function soumettre(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();
    setEnCours(true);
    setErreur(null);

    try {
      const profil = await connexion({
        ...(identifiant.includes('@')
          ? { email: identifiant.trim() }
          : { telephone: identifiant.trim() }),
        mot_de_passe: motDePasse,
      });

      navigate(accueilPourRole(profil.role), { replace: true });
    } catch (erreurConnexion) {
      setErreur(messageErreur(erreurConnexion));
    } finally {
      setEnCours(false);
    }
  }

  return (
    <AuthShell>
      <h1 className="text-3xl font-bold text-souk-900">Bon retour 👋</h1>
      <p className="mt-1 text-sm text-encre-600">Connectez-vous à votre espace Souk.</p>

      <form
        onSubmit={(evenement) => void soumettre(evenement)}
        className="mt-6 space-y-4 rounded-xl border border-encre-200/80 bg-white p-6 shadow-carte"
      >
        {erreur ? <Alerte>{erreur}</Alerte> : null}

        <Champ libelle="Téléphone ou email">
          <input
            type="text"
            required
            autoComplete="username"
            value={identifiant}
            onChange={(evenement) => setIdentifiant(evenement.target.value)}
            className={classesChamp}
            placeholder="0600000001 ou nom@souk.ma"
          />
        </Champ>

        <Champ libelle="Mot de passe">
          <input
            type="password"
            required
            autoComplete="current-password"
            value={motDePasse}
            onChange={(evenement) => setMotDePasse(evenement.target.value)}
            className={classesChamp}
          />
        </Champ>

        <button type="submit" disabled={enCours} className={`w-full ${classesBoutonPrimaire}`}>
          {enCours ? 'Connexion…' : 'Se connecter'}
        </button>

        <p className="text-center text-sm text-encre-600">
          Pas encore de compte ?{' '}
          <Link to="/register" className="font-semibold text-souk-700 hover:underline">
            Créer un compte
          </Link>
        </p>
      </form>

      <p className="mt-4 text-center text-xs text-encre-500">
        Comptes de démonstration :{' '}
        <span className="rounded bg-kraft px-1.5 py-0.5 font-mono">0600000001 / MotDePasse123!</span>
      </p>
    </AuthShell>
  );
}
