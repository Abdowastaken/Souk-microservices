<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Mise à jour des paramètres d'un stock marchand.
 */
class StockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'prix_vente_kg' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'seuil_alerte_kg' => ['sometimes', 'required', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'prix_vente_kg.gt' => 'Le prix de vente doit être strictement positif.',
            'seuil_alerte_kg.min' => 'Le seuil d’alerte ne peut pas être négatif.',
        ];
    }
}
