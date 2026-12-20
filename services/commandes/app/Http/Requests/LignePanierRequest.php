<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Ajout ou modification d'une ligne du panier client (repris de b70cf22).
 * Le stock vient de l'URL pour la modification, du corps pour l'ajout.
 */
class LignePanierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $stockDansUrl = $this->route('stock') !== null;

        return [
            'stock_id' => [$stockDansUrl ? 'prohibited' : 'required', 'integer', 'min:1'],
            'quantite_kg' => ['required', 'numeric', 'gt:0', 'max:99999'],
        ];
    }

    public function messages(): array
    {
        return [
            'stock_id.required' => 'Le produit est obligatoire.',
            'quantite_kg.required' => 'La quantité est obligatoire.',
            'quantite_kg.numeric' => 'La quantité doit être un nombre.',
            'quantite_kg.gt' => 'La quantité doit être strictement positive.',
        ];
    }
}
