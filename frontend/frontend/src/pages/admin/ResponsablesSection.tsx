import { useState, type FormEvent } from 'react';
import { authApi } from '../../api/authApi';
import { marcheApi } from '../../api/marcheApi';
import { useAction } from '../../hooks/useAction';
import { useRequete } from '../../hooks/useRequete';
import type { DonneesResponsable } from '../../types/auth';
import {
  formaterDateHeure,
} from '../../i18n/libelles';
import { Alerte, Badge, Carte, Champ, Chargement, EtatVide } from '../../components/ui';
import {
  classesBoutonPrimaire,
  classesChamp,
  classesTableau,
  classesTd,
  classesTh,
} from '../../styles/ui';

interface FormulaireResponsable {
  nom: string;
  prenom: string;
  telephone: string;
  email: string;
  ville: string;
  adresse: string;
  motDePasse: string;
  confirmation: string;
  marcheId: string;
}

const FORMULAIRE_VIDE: FormulaireResponsable = {
  nom: '',
  prenom: '',
  telephone: '',
  email: '',
  ville: '',
  adresse: '',
  motDePasse: '',
  confirmation: '',
  marcheId: '',
};

export function ResponsablesSection() {
  const marches = useRequete('marches-responsables', () => marcheApi.listerMarches());
  const responsables = useRequete('utilisateurs-responsables', () =>
    authApi.listerUtilisateurs({ role: 'responsable' }),
  );
  const [formulaire, setFormulaire] = useState<FormulaireResponsable>(FORMULAIRE_VIDE);
  const [message, setMessage] = useState<string | null>(null);

  const creer = useAction((donnees: DonneesResponsable) =>
    authApi.creerResponsable(donnees),
  );

  function modifier<Cle extends keyof FormulaireResponsable>(
    champ: Cle,
    valeur: FormulaireResponsable[Cle],
  ) {
    setFormulaire((precedent) => ({ ...precedent, [champ]: valeur }));
  }

  async function soumettre(evenement: FormEvent<HTMLFormElement>) {
    evenement.preventDefault();
    setMessage(null);

    if (formulaire.motDePasse !== formulaire.confirmation) {
      setMessage('La confirmation du mot de passe ne correspond pas.');
      return;
    }

    const resultat = await creer.executer({
      nom: formulaire.nom,
      prenom: formulaire.prenom || undefined,
      telephone: formulaire.telephone,
      email: formulaire.email || undefined,
      ville: formulaire.ville || undefined,
      adresse: formulaire.adresse || undefined,
      mot_de_passe: formulaire.motDePasse,
      mot_de_passe_confirmation: formulaire.confirmation,
      marche_id: formulaire.marcheId,
    });

    if (resultat) {
      setMessage('Responsable créé.');
      setFormulaire(FORMULAIRE_VIDE);
      responsables.recharger();
    }
  }

  return (
    <div className="space-y-5">
      <Carte
        titre="Créer un responsable de marché"
        description="Un responsable est rattaché à un marché unique et arbitre ses litiges."
      >
        <form onSubmit={(evenement) => void soumettre(evenement)} className="space-y-4">
          {creer.erreur ? <Alerte>{creer.erreur}</Alerte> : null}
          {message ? (
            <Alerte ton={message.includes('ne correspond') ? 'danger' : 'succes'}>
              {message}
            </Alerte>
          ) : null}

          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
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
            <Champ libelle="Téléphone">
              <input
                required
                value={formulaire.telephone}
                onChange={(evenement) => modifier('telephone', evenement.target.value)}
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
                value={formulaire.ville}
                onChange={(evenement) => modifier('ville', evenement.target.value)}
                className={classesChamp}
              />
            </Champ>
            <Champ libelle="Marché de rattachement">
              <select
                required
                value={formulaire.marcheId}
                onChange={(evenement) => modifier('marcheId', evenement.target.value)}
                className={classesChamp}
              >
                <option value="">Choisir un marché…</option>
                {(marches.donnees ?? []).map((marche) => (
                  <option key={marche.id} value={marche.id}>
                    {marche.nom} — {marche.ville}
                  </option>
                ))}
              </select>
            </Champ>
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
            <Champ libelle="Confirmation">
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

          <button
            type="submit"
            disabled={creer.enCours}
            className={classesBoutonPrimaire}
          >
            {creer.enCours ? 'Création…' : 'Créer le responsable'}
          </button>
        </form>
      </Carte>

      <Carte titre="Responsables" description="Comptes responsables connus de la plateforme.">
        {responsables.erreur ? <Alerte>{responsables.erreur}</Alerte> : null}
        {responsables.chargement ? <Chargement /> : null}
        {!responsables.chargement && (responsables.donnees ?? []).length === 0 ? (
          <EtatVide>Aucun responsable.</EtatVide>
        ) : null}

        {(responsables.donnees ?? []).length > 0 ? (
          <div className="overflow-x-auto">
            <table className={classesTableau}>
              <thead>
                <tr>
                  <th className={classesTh}>Responsable</th>
                  <th className={classesTh}>Téléphone</th>
                  <th className={classesTh}>Email</th>
                  <th className={classesTh}>Marché</th>
                  <th className={classesTh}>Statut</th>
                  <th className={classesTh}>Dernière connexion</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-encre-100">
                {(responsables.donnees ?? []).map((utilisateur) => (
                  <tr key={utilisateur.id}>
                    <td className={classesTd}>
                      {[utilisateur.prenom, utilisateur.nom].filter(Boolean).join(' ')}
                    </td>
                    <td className={classesTd}>{utilisateur.telephone}</td>
                    <td className={classesTd}>{utilisateur.email ?? '—'}</td>
                    <td className={classesTd}>{utilisateur.marche_id ?? '—'}</td>
                    <td className={classesTd}>
                      <Badge ton={utilisateur.statut === 'actif' ? 'succes' : 'danger'}>
                        {utilisateur.statut === 'actif' ? 'Actif' : 'Suspendu'}
                      </Badge>
                    </td>
                    <td className={classesTd}>
                      {formaterDateHeure(utilisateur.derniere_connexion)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : null}
      </Carte>
    </div>
  );
}
