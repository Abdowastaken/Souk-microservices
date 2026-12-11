<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Création d'une vente de détail en brouillon.
 */
class VenteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'lignes' => ['required', 'array', 'min:1', 'max:100'],
            'lignes.*.stock_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lignes.*.quantite_kg' => ['required', 'numeric', 'gt:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'lignes.required' => 'La vente doit contenir au moins une ligne.',
            'lignes.*.stock_id.distinct' => 'Un stock ne peut apparaître qu’une seule fois dans la vente.',
            'lignes.*.quantite_kg.gt' => 'La quantité vendue doit être strictement positive.',
        ];
    }
}
