<?php

namespace App\Http\Requests;

use App\Support\Statistiques;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Paramètre commun des endpoints de statistiques : ?mois=N (1 à 24, défaut 6).
 */
class StatistiquesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mois' => ['nullable', 'integer', 'min:1', 'max:'.Statistiques::MOIS_MAX],
        ];
    }

    public function messages(): array
    {
        return [
            'mois.integer' => 'Le nombre de mois doit être un entier.',
            'mois.min' => 'Le nombre de mois doit être au moins 1.',
            'mois.max' => 'Le nombre de mois ne peut pas dépasser '.Statistiques::MOIS_MAX.'.',
        ];
    }

    public function statistiques(): Statistiques
    {
        return new Statistiques((int) ($this->validated()['mois'] ?? Statistiques::MOIS_DEFAUT));
    }
}
