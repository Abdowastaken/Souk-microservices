<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Signalement d'un échec de livraison : le motif est obligatoire.
 */
class SignalerEchecRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'motif' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'motif.required' => 'Le motif de l’échec est obligatoire.',
        ];
    }
}
