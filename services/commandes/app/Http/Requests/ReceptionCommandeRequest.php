<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Réception d'une commande par le marchand.
 *
 * Chaque ligne de la commande doit être fournie avec la quantité réellement
 * reçue. Un motif explicite (qualité, autre) crée une réclamation même si le
 * poids est complet ; un poids inférieur crée automatiquement une réclamation
 * « poids_manquant ».
 */
class ReceptionCommandeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'lignes' => ['required', 'array', 'min:1', 'max:50'],
            'lignes.*.ligne_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lignes.*.quantite_recue_kg' => ['required', 'numeric', 'min:0'],
            'lignes.*.motif' => ['nullable', 'in:poids_manquant,qualite,autre'],
            'lignes.*.description' => ['nullable', 'string', 'max:2000'],
            'lignes.*.photo_url' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'lignes.required' => 'Les quantités reçues sont obligatoires.',
            'lignes.*.ligne_id.distinct' => 'Une ligne ne peut être réceptionnée qu’une seule fois.',
            'lignes.*.quantite_recue_kg.min' => 'La quantité reçue ne peut pas être négative.',
            'lignes.*.motif.in' => 'Le motif doit être « poids_manquant », « qualite » ou « autre ».',
        ];
    }
}
