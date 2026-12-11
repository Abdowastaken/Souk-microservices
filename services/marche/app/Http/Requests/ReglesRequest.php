<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Règles d'un marché réglables par le responsable :
 * tolérance de poids et seuils de strikes.
 */
class ReglesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tolerance_poids_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'seuil_alerte_strikes' => ['required', 'integer', 'min:1', 'max:100'],
            'seuil_suspension_strikes' => ['required', 'integer', 'gt:seuil_alerte_strikes', 'max:100'],
            'duree_strike_mois' => ['required', 'integer', 'min:1', 'max:24'],
        ];
    }

    public function messages(): array
    {
        return [
            'tolerance_poids_pct.required' => 'La tolérance de poids est obligatoire.',
            'seuil_alerte_strikes.required' => 'Le seuil d’alerte est obligatoire.',
            'seuil_suspension_strikes.required' => 'Le seuil de suspension est obligatoire.',
            'seuil_suspension_strikes.gt' => 'Le seuil de suspension doit être supérieur au seuil d’alerte.',
            'duree_strike_mois.required' => 'La durée d’un strike est obligatoire.',
        ];
    }
}
