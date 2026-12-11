<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Enregistrement d'un paiement (partiel ou total) sur une commande acceptée.
 */
class PaiementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'montant' => ['required', 'numeric', 'gt:0'],
            'mode' => ['required', 'in:especes,virement,cheque,autre'],
            'date_paiement' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'montant.gt' => 'Le montant du paiement doit être strictement positif.',
            'mode.in' => 'Le mode de paiement doit être « especes », « virement », « cheque » ou « autre ».',
        ];
    }
}
