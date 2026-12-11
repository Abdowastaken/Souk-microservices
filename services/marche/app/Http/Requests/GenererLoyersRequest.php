<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Génération des loyers d'un mois donné (format AAAA-MM).
 */
class GenererLoyersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mois' => ['required', 'date_format:Y-m'],
        ];
    }

    public function messages(): array
    {
        return [
            'mois.required' => 'Le mois est obligatoire.',
            'mois.date_format' => 'Le mois doit être au format AAAA-MM.',
        ];
    }
}
