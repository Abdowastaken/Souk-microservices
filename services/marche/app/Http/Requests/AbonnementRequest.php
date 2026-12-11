<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Abonnement mensuel d'un marché, créé ou modifié par un admin.
 */
class AbonnementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $creation = $this->isMethod('post');

        return [
            'montant' => [$creation ? 'required' : 'sometimes', 'numeric', 'min:0', 'max:9999999999.99'],
            'date_debut' => [$creation ? 'required' : 'sometimes', 'date'],
            'date_fin' => [$creation ? 'required' : 'sometimes', 'date', 'after_or_equal:date_debut'],
            'statut' => ['sometimes', 'in:actif,expire,annule'],
        ];
    }

    public function messages(): array
    {
        return [
            'montant.required' => 'Le montant de l’abonnement est obligatoire.',
            'date_debut.required' => 'La date de début est obligatoire.',
            'date_fin.required' => 'La date de fin est obligatoire.',
            'date_fin.after_or_equal' => 'La date de fin doit suivre la date de début.',
        ];
    }
}
