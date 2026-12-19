<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtres de liste des livraisons (statut, marché, commande).
 */
class FiltresLivraisonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'statut' => ['nullable', 'in:a_affecter,acceptee,en_cours,livree,echec'],
            'marche_id' => ['nullable', 'integer', 'min:1'],
            'commande_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'statut.in' => 'Le statut de livraison demandé est inconnu.',
        ];
    }
}
