<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Réservation de stock demandée par commandes (route interne).
 */
class ReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'commande_id' => ['required', 'integer', 'min:1'],
            'offre_id' => ['required', 'integer', 'min:1'],
            'quantite_kg' => ['required', 'numeric', 'min:0.001', 'max:9999999.999'],
            'marche_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'commande_id.required' => 'Le numéro de commande est obligatoire.',
            'offre_id.required' => 'L’offre est obligatoire.',
            'quantite_kg.required' => 'La quantité à réserver est obligatoire.',
            'quantite_kg.min' => 'La quantité réservée doit être strictement positive.',
        ];
    }
}
