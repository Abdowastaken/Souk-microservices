<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Ajout ou modification d'une ligne du panier client.
 * L'offre vient de l'URL pour la modification, du corps pour l'ajout.
 */
class LignePanierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Modification : l'offre vient de l'URL ; ajout : du corps de la requête.
        $offreDansUrl = $this->route('offre') !== null;

        return [
            'offre_id' => [$offreDansUrl ? 'nullable' : 'required', 'integer', 'min:1'],
            'quantite_kg' => ['required', 'numeric', 'gt:0', 'max:99999'],
        ];
    }

    public function messages(): array
    {
        return [
            'offre_id.required' => 'L’offre est obligatoire.',
            'quantite_kg.required' => 'La quantité est obligatoire.',
            'quantite_kg.gt' => 'La quantité doit être strictement positive.',
        ];
    }
}
