<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Réservation de stock pour une commande client (appel interne de commandes).
 */
class ReservationClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'commande_client_id' => ['required', 'integer', 'min:1'],
            'marchand_id' => ['required', 'integer', 'min:1'],
            'lignes' => ['required', 'array', 'min:1', 'max:50'],
            'lignes.*.stock_id' => ['required', 'integer', 'min:1'],
            'lignes.*.quantite_kg' => ['required', 'numeric', 'gt:0', 'max:99999'],
        ];
    }

    public function messages(): array
    {
        return [
            'lignes.required' => 'La réservation doit contenir au moins une ligne.',
            'lignes.*.quantite_kg.gt' => 'La quantité doit être strictement positive.',
        ];
    }
}
