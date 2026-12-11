<?php

namespace App\Http\Requests;

use App\Models\Utilisateur;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Création d'un compte responsable par un administrateur.
 * Un responsable est toujours rattaché à un marché (ck_marche_requis).
 */
class CreerResponsableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:100'],
            'prenom' => ['nullable', 'string', 'max:100'],
            'date_naissance' => ['nullable', 'date', 'before:today'],
            'sexe' => ['nullable', 'in:homme,femme'],
            'cin' => ['nullable', 'string', 'max:20'],
            'telephone' => ['required', 'string', 'max:20', 'unique:utilisateurs,telephone'],
            'email' => ['nullable', 'email', 'max:150', 'unique:utilisateurs,email'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'string', 'max:100'],
            'mot_de_passe' => ['required', 'string', 'min:8', 'confirmed'],
            'marche_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $cin = $this->input('cin');

                if (is_string($cin) && trim($cin) !== '' && Utilisateur::where('cin_hash', Utilisateur::hacherCin($cin))->exists()) {
                    $validator->errors()->add('cin', 'Ce CIN est déjà utilisé par un autre compte.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'marche_id.required' => 'Le marché de rattachement est obligatoire pour un responsable.',
            'telephone.unique' => 'Ce téléphone est déjà utilisé.',
            'email.unique' => 'Cet email est déjà utilisé.',
            'mot_de_passe.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
        ];
    }
}
