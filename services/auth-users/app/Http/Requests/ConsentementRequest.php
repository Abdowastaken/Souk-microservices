<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Accord ou retrait du consentement à l'analyse des données (PUT /api/auth/moi/consentement).
 * Un client sans consentement n'apparaît plus dans v_clients_analyse.
 */
class ConsentementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'consentement_donnees' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'consentement_donnees.required' => 'Le consentement (true ou false) est obligatoire.',
            'consentement_donnees.boolean' => 'Le consentement doit valoir true ou false.',
        ];
    }
}
