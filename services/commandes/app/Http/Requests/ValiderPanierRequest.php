<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation du panier (tunnel de commande) : mode, adresse et contact.
 */
class ValiderPanierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mode_livraison' => ['required', 'in:livraison,retrait'],
            'adresse' => ['required_if:mode_livraison,livraison', 'nullable', 'string', 'max:255'],
            'telephone_contact' => ['required', 'string', 'regex:/^[0-9+ ().-]{8,20}$/'],
            'date_souhaitee' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'mode_livraison.required' => 'Le mode de livraison est obligatoire.',
            'mode_livraison.in' => 'Le mode de livraison doit être « livraison » ou « retrait ».',
            'adresse.required_if' => 'L’adresse de livraison est obligatoire.',
            'telephone_contact.required' => 'Un numéro de téléphone de contact est obligatoire.',
            'telephone_contact.regex' => 'Le numéro de téléphone n’est pas valide.',
            'date_souhaitee.after_or_equal' => 'La date souhaitée ne peut pas être passée.',
        ];
    }
}
