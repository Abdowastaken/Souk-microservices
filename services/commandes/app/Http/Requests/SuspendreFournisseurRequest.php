<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Suspension d'un fournisseur sur le marché du responsable connecté.
 */
class SuspendreFournisseurRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'motif' => ['required', 'string', 'max:255'],
            'date_fin' => ['nullable', 'date', 'after:now'],
        ];
    }

    public function messages(): array
    {
        return [
            'motif.required' => 'Le motif de la suspension est obligatoire.',
            'date_fin.after' => 'La date de fin doit être postérieure à maintenant.',
        ];
    }
}
