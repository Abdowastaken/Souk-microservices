<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation du panier : mode de réception, contact et, pour une livraison,
 * adresse et ville (repris de b70cf22, champs alignés sur commandes_client).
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
            'mode_reception' => ['required', 'in:livraison,retrait'],
            'telephone_contact' => ['required', 'string', 'regex:/^[0-9+ ().-]{8,20}$/'],
            'adresse_livraison' => ['required_if:mode_reception,livraison', 'nullable', 'string', 'max:255'],
            'ville' => ['required_if:mode_reception,livraison', 'nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'date_souhaitee' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'mode_reception.required' => 'Choisissez le retrait chez le marchand ou la livraison.',
            'mode_reception.in' => 'Le mode de réception doit être « retrait » ou « livraison ».',
            'telephone_contact.required' => 'Un numéro de téléphone de contact est obligatoire.',
            'telephone_contact.regex' => 'Le numéro de téléphone n’est pas valide.',
            'adresse_livraison.required_if' => 'L’adresse de livraison est obligatoire.',
            'adresse_livraison.max' => 'L’adresse ne doit pas dépasser 255 caractères.',
            'ville.required_if' => 'La ville de livraison est obligatoire.',
            'note.max' => 'La note ne doit pas dépasser 500 caractères.',
            'date_souhaitee.date_format' => 'La date souhaitée doit être au format AAAA-MM-JJ.',
            'date_souhaitee.after_or_equal' => 'La date souhaitée ne peut pas être passée.',
        ];
    }
}
