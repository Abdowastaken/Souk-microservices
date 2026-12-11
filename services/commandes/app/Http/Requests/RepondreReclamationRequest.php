<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Réponse du fournisseur à une réclamation : acceptation ou contestation.
 */
class RepondreReclamationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:accepte,conteste'],
            'reponse_fournisseur' => ['required', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'decision.in' => 'La décision doit être « accepte » ou « conteste ».',
            'reponse_fournisseur.required' => 'La réponse du fournisseur est obligatoire.',
        ];
    }
}
