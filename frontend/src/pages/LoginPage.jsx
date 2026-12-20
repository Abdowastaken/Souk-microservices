import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { LogIn } from 'lucide-react';
import { messageErreur } from '../api/client';
import { accueilPourRole } from '../config/acces';
import { useAuth } from '../context/AuthContext';
import { TEXTES_AUTH } from '../i18n/textes';
import { AuthShell } from '../components/AuthShell';
import { Alerte, Button, Input } from '../components/ui';

const T = TEXTES_AUTH.connexion;

export function LoginPage() {
  const { utilisateur, connexion } = useAuth();
  const navigate = useNavigate();
  const [identifiant, setIdentifiant] = useState('');
  const [motDePasse, setMotDePasse] = useState('');
  const [enCours, setEnCours] = useState(false);
  const [erreur, setErreur] = useState(null);

  useEffect(() => {
    if (utilisateur) {
      navigate(accueilPourRole(utilisateur.role), { replace: true });
    }
  }, [utilisateur, navigate]);

  async function soumettre(evenement) {
    evenement.preventDefault();
    setEnCours(true);
    setErreur(null);

    try {
      const profil = await connexion({
        ...(identifiant.includes('@') ? { email: identifiant.trim() } : { telephone: identifiant.trim() }),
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
      <h1 className="font-display text-3xl font-semibold sm:text-4xl">{T.titre}</h1>
      <p className="mt-1.5 text-encre-600">{T.description}</p>
      <form
        onSubmit={(evenement) => void soumettre(evenement)}
        className="mt-6 space-y-5 rounded-2xl border border-encre-200/70 bg-white p-6 shadow-carte sm:p-8"
      >
        {erreur ? <Alerte>{erreur}</Alerte> : null}
        <Input
          libelle={T.identifiant}
          required
          autoComplete="username"
          value={identifiant}
          onChange={(e) => setIdentifiant(e.target.value)}
          placeholder={T.identifiantPlaceholder}
        />
        <Input
          libelle={T.motDePasse}
          type="password"
          required
          autoComplete="current-password"
          value={motDePasse}
          onChange={(e) => setMotDePasse(e.target.value)}
        />
        <Button type="submit" icone={LogIn} enCours={enCours} className="w-full py-3">
          {enCours ? T.enCours : T.bouton}
        </Button>
        <p className="text-center text-sm text-encre-600">
          {T.pasDeCompte}{' '}
          <Link to="/register" className="font-semibold text-souk-700 hover:underline">{T.creer}</Link>
        </p>
      </form>
    </AuthShell>
  );
}
