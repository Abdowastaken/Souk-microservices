<?php

namespace App\Http\Requests;

use App\Support\UtilisateurConnecte;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Modification du profil par le client lui-même (PUT /api/auth/moi/profil).
 *
 * Modification partielle : seuls les champs envoyés changent. L'identité
 * (nom, prénom, date de naissance, sexe, CIN) n'est pas modifiable par le
 * client : l'envoyer est refusé (422) plutôt qu'ignoré, pour que le frontend
 * ne croie pas l'avoir modifiée. Le consentement a sa propre route.
 */
class ModifierProfilClientRequest extends FormRequest
{
    /** Champs du compte modifiables par le client. */
    public const CHAMPS_COMPTE = ['telephone', 'email', 'adresse', 'ville'];

    /** Champs du profil client modifiables. */
    public const CHAMPS_PROFIL = ['quartier', 'profession', 'taille_foyer', 'mode_reception_prefere', 'canal_decouverte'];

    private const CHAMPS_INTERDITS = ['nom', 'prenom', 'date_naissance', 'sexe', 'cin', 'role', 'marche_id', 'statut', 'mot_de_passe'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $compte = UtilisateurConnecte::id($this);

        $regles = [
            'telephone' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('utilisateurs', 'telephone')->ignore($compte)],
            'email' => ['sometimes', 'nullable', 'email', 'max:150', Rule::unique('utilisateurs', 'email')->ignore($compte)],
            'adresse' => ['sometimes', 'required', 'string', 'max:255'],
            'ville' => ['sometimes', 'required', 'string', 'max:100'],

            'client' => ['sometimes', 'array'],
            'client.quartier' => ['sometimes', 'required', 'string', 'max:100'],
            'client.profession' => ['sometimes', 'nullable', 'string', 'max:100'],
            'client.taille_foyer' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:30'],
            'client.mode_reception_prefere' => ['sometimes', 'required', 'in:livraison,retrait'],
            'client.canal_decouverte' => ['sometimes', 'required', 'in:bouche_a_oreille,reseaux_sociaux,publicite,autre'],
            'client.consentement_donnees' => ['prohibited'],
            'client.date_consentement' => ['prohibited'],
        ];

        foreach (self::CHAMPS_INTERDITS as $champ) {
            $regles[$champ] = ['prohibited'];
        }

        return $regles;
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $compte = array_intersect(self::CHAMPS_COMPTE, array_keys($this->all()));
                $profil = array_intersect(self::CHAMPS_PROFIL, array_keys((array) $this->input('client', [])));

                if ($compte === [] && $profil === []) {
                    $validator->errors()->add('profil', 'Aucune donnée modifiable n\'a été envoyée.');
                }
            },
        ];
    }

    public function messages(): array
    {
        $messages = [
            'telephone.required' => 'Le téléphone ne peut pas être vide.',
            'telephone.unique' => 'Ce téléphone est déjà utilisé.',
            'email.unique' => 'Cet email est déjà utilisé.',
            'adresse.required' => 'L\'adresse ne peut pas être vide.',
            'ville.required' => 'La ville ne peut pas être vide.',
            'client.quartier.required' => 'Le quartier ne peut pas être vide.',
            'client.mode_reception_prefere.in' => 'Le mode de réception doit être livraison ou retrait.',
            'client.consentement_donnees.prohibited' => 'Le consentement se modifie via PUT /api/auth/moi/consentement.',
            'client.date_consentement.prohibited' => 'La date de consentement n\'est pas modifiable.',
        ];

        foreach (self::CHAMPS_INTERDITS as $champ) {
            $messages[$champ.'.prohibited'] = 'Ce champ n\'est pas modifiable par le client.';
        }

        return $messages;
    }
}
