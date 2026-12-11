<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Arbitrage d'une réclamation par le responsable du marché.
 */
class ArbitrerReclamationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:validee,rejetee'],
            'motif' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'decision.in' => 'La décision doit être « validee » ou « rejetee ».',
        ];
    }
}
