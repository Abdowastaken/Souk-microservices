<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Publication ou mise à jour d'une offre par un fournisseur validé.
 */
class OffreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $creation = $this->isMethod('post');

        return [
            'produit_id' => [$creation ? 'required' : 'sometimes', 'integer', 'min:1'],
            'quantite_disponible_kg' => [$creation ? 'required' : 'sometimes', 'numeric', 'min:0', 'max:9999999.999'],
            'quantite_min_kg' => ['sometimes', 'numeric', 'min:0', 'max:9999999.999'],
            'prix_kg' => [$creation ? 'required' : 'sometimes', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'qualite' => ['sometimes', 'in:extra,premiere,deuxieme'],
            'date_disponibilite' => ['nullable', 'date'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $disponible = $this->input('quantite_disponible_kg');
                $minimum = $this->input('quantite_min_kg');

                if ($disponible !== null && $minimum !== null && (float) $minimum > (float) $disponible) {
                    $validator->errors()->add(
                        'quantite_min_kg',
                        'La quantité minimum ne peut pas dépasser la quantité disponible.',
                    );
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'produit_id.required' => 'Le produit est obligatoire.',
            'quantite_disponible_kg.required' => 'La quantité disponible est obligatoire.',
            'prix_kg.required' => 'Le prix au kilo est obligatoire.',
            'prix_kg.min' => 'Le prix au kilo doit être strictement positif.',
            'qualite.in' => 'La qualité doit être extra, premiere ou deuxieme.',
        ];
    }
}
