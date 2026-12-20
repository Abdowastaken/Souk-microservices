<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Création manuelle (admin) ou interne (service) d'une mission de livraison.
 * Les identifiants inter-services sont acceptés en entier ou en chaîne
 * numérique, puis normalisés en chaînes dans le service métier.
 */
class CreerLivraisonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'commande_id' => ['required', 'integer', 'min:1'],
            'client_id' => ['required', 'integer', 'min:1'],
            'client_nom' => ['nullable', 'string', 'max:100'],
            'client_prenom' => ['nullable', 'string', 'max:100'],
            'marchand_id' => ['required', 'integer', 'min:1'],
            'marche_id' => ['nullable', 'integer', 'min:1'],
            'mode_livraison' => ['nullable', 'string', 'max:30'],
            'adresse' => ['required', 'string', 'max:255'],
            'ville' => ['required', 'string', 'max:100'],
            'telephone_client' => ['required', 'string', 'max:30'],
            'date_souhaitee' => ['nullable', 'date_format:Y-m-d'],
            'montant_total' => ['nullable', 'numeric', 'min:0'],
            'lignes' => ['nullable', 'array'],
            'lignes.*.produit_id' => ['required_with:lignes', 'integer', 'min:1'],
            'lignes.*.produit_nom' => ['required_with:lignes', 'string', 'max:100'],
            'lignes.*.quantite_kg' => ['required_with:lignes', 'numeric', 'gt:0'],
            'lignes.*.prix_kg' => ['required_with:lignes', 'numeric', 'min:0'],
            'lignes_json' => ['nullable', 'array'],
            'lignes_json.*.produit_id' => ['required_with:lignes_json', 'integer', 'min:1'],
            'lignes_json.*.produit_nom' => ['required_with:lignes_json', 'string', 'max:100'],
            'lignes_json.*.quantite_kg' => ['required_with:lignes_json', 'numeric', 'gt:0'],
            'lignes_json.*.prix_kg' => ['required_with:lignes_json', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'commande_id.required' => 'La commande est obligatoire.',
            'client_id.required' => 'Le client est obligatoire.',
            'marchand_id.required' => 'Le marchand est obligatoire.',
            'adresse.required' => 'L’adresse de livraison est obligatoire.',
            'ville.required' => 'La ville est obligatoire.',
            'telephone_client.required' => 'Le téléphone du client est obligatoire.',
        ];
    }
}
