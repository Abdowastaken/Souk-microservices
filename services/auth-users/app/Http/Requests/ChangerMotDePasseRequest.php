<?php

namespace App\Http\Requests;

use App\Models\Utilisateur;
use App\Support\UtilisateurConnecte;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;

/**
 * Changement de mot de passe par le client connecté (POST /api/auth/moi/mot-de-passe).
 * Le nouveau mot de passe suit les règles de l'inscription (8 caractères
 * minimum, confirmation).
 */
class ChangerMotDePasseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ancien_mot_de_passe' => ['required', 'string'],
            'mot_de_passe' => ['required', 'string', 'min:8', 'confirmed', 'different:ancien_mot_de_passe'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $ancien = $this->input('ancien_mot_de_passe');

                if (! is_string($ancien) || $ancien === '') {
                    return;
                }

                $utilisateur = Utilisateur::find(UtilisateurConnecte::id($this));

                if (! $utilisateur || ! Hash::check($ancien, $utilisateur->mot_de_passe)) {
                    $validator->errors()->add('ancien_mot_de_passe', 'L\'ancien mot de passe est incorrect.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'ancien_mot_de_passe.required' => 'L\'ancien mot de passe est obligatoire.',
            'mot_de_passe.required' => 'Le nouveau mot de passe est obligatoire.',
            'mot_de_passe.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
            'mot_de_passe.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
            'mot_de_passe.different' => 'Le nouveau mot de passe doit être différent de l\'ancien.',
        ];
    }
}
