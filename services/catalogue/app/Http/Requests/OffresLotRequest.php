<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Lecture en lot d'offres par un autre service (commandes), afin de copier
 * produit_nom et prix_kg au moment de la création d'une commande.
 */
class OffresLotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'offre_ids' => ['required', 'array', 'min:1', 'max:100'],
            'offre_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'offre_ids.required' => 'La liste des offres est obligatoire.',
            'offre_ids.array' => 'La liste des offres est invalide.',
            'offre_ids.*.distinct' => 'Une offre ne peut apparaître qu’une seule fois.',
        ];
    }
}
