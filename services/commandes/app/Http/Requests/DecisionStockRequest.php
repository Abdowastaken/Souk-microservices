<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Décision du marchand après un échec de livraison.
 */
class DecisionStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:remettre_en_stock,perte'],
        ];
    }

    public function messages(): array
    {
        return [
            'decision.required' => 'Choisissez : remettre en stock ou déclarer perdue.',
            'decision.in' => 'La décision doit être « remettre_en_stock » ou « perte ».',
        ];
    }
}
