<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Création d'une commande par un marchand.
 *
 * Toutes les offres doivent appartenir au même fournisseur (une commande =
 * un fournisseur). produit_nom et prix_kg sont copiés depuis catalogue au
 * moment de la création : le payload ne les accepte pas.
 */
class StoreCommandeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mode_livraison' => ['required', 'in:livraison,retrait'],
            'date_souhaitee' => ['nullable', 'date', 'after_or_equal:today'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'lignes' => ['required', 'array', 'min:1', 'max:50'],
            'lignes.*.offre_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lignes.*.quantite_kg' => ['required', 'numeric', 'gt:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'mode_livraison.required' => 'Le mode de livraison est obligatoire.',
            'mode_livraison.in' => 'Le mode de livraison doit être « livraison » ou « retrait ».',
            'date_souhaitee.after_or_equal' => 'La date souhaitée ne peut pas être passée.',
            'lignes.required' => 'La commande doit contenir au moins une ligne.',
            'lignes.*.offre_id.distinct' => 'Une offre ne peut apparaître qu’une seule fois.',
            'lignes.*.quantite_kg.gt' => 'La quantité commandée doit être strictement positive.',
        ];
    }
}
