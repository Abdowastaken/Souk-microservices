<?php

namespace App\Http\Requests;

use App\Models\Utilisateur;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Inscription d'un marchand ou d'un fournisseur.
 * Les comptes admin et responsable ne sont créés que par un admin.
 */
class InscriptionRequest extends FormRequest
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
            'role' => ['required', 'in:marchand,fournisseur'],

            // Un marchand est rattaché à un marché (contrainte ck_marche_requis).
            'marche_id' => ['required_if:role,marchand', 'nullable', 'integer', 'min:1'],

            'fournisseur' => ['required_if:role,fournisseur', 'nullable', 'array'],
            'fournisseur.type' => ['required_if:role,fournisseur', 'in:ferme,cultivateur,cooperative,autre'],
            'fournisseur.ville' => ['required_if:role,fournisseur', 'string', 'max:100'],
            'fournisseur.adresse' => ['nullable', 'string', 'max:255'],
            'fournisseur.superficie_ha' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'fournisseur.cultures_principales' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $cin = $this->input('cin');

                if (is_string($cin) && trim($cin) !== '' && Utilisateur::hacherCin($cin) !== null) {
                    $existe = Utilisateur::where('cin_hash', Utilisateur::hacherCin($cin))->exists();

                    if ($existe) {
                        $validator->errors()->add('cin', 'Ce CIN est déjà utilisé par un autre compte.');
                    }
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'nom.required' => 'Le nom est obligatoire.',
            'telephone.required' => 'Le téléphone est obligatoire.',
            'telephone.unique' => 'Ce téléphone est déjà utilisé.',
            'email.unique' => 'Cet email est déjà utilisé.',
            'mot_de_passe.required' => 'Le mot de passe est obligatoire.',
            'mot_de_passe.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
            'mot_de_passe.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
            'marche_id.required_if' => 'Un marchand doit être rattaché à un marché.',
            'fournisseur.required_if' => 'Le profil fournisseur est obligatoire.',
            'fournisseur.type.required_if' => 'Le type de fournisseur est obligatoire.',
            'fournisseur.ville.required_if' => 'La ville du fournisseur est obligatoire.',
        ];
    }
}
