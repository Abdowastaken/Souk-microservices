<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Mouvement manuel de stock : perte ou ajustement (positif ou négatif).
 */
class MouvementStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'in:perte,ajustement'],
            'quantite_kg' => ['required', 'numeric'],
            'motif' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.in' => 'Le type doit être « perte » ou « ajustement ».',
            'quantite_kg.required' => 'La quantité du mouvement est obligatoire.',
        ];
    }
}
