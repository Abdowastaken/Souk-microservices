<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Mise à jour du statut d'un loyer (a_payer / paye / en_retard).
 */
class LoyerPaiementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'statut' => ['required', 'in:a_payer,paye,en_retard'],
            'date_paiement' => ['nullable', 'date'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                if ($this->input('statut') === 'paye' && $this->input('date_paiement') === null) {
                    $validator->errors()->add('date_paiement', 'La date de paiement est obligatoire pour un loyer payé.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'statut.required' => 'Le statut du loyer est obligatoire.',
        ];
    }
}
