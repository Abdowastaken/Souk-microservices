<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Création (POST) ou mise à jour (PUT/PATCH) d'un marché par un admin.
 */
class MarcheRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $creation = $this->isMethod('post');

        return [
            'nom' => [$creation ? 'required' : 'sometimes', 'string', 'max:150'],
            'ville' => [$creation ? 'required' : 'sometimes', 'string', 'max:100'],
            'adresse' => ['nullable', 'string', 'max:255'],
            // Coordonnées GPS : toutes deux ou aucune (point de départ des livraisons).
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'responsable_id' => ['nullable', 'integer', 'min:1'],
            'tolerance_poids_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'seuil_alerte_strikes' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'seuil_suspension_strikes' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'duree_strike_mois' => ['sometimes', 'integer', 'min:1', 'max:24'],
            'statut' => ['sometimes', 'in:actif,inactif'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $alerte = $this->input('seuil_alerte_strikes');
                $suspension = $this->input('seuil_suspension_strikes');

                if ($alerte !== null && $suspension !== null && (int) $suspension <= (int) $alerte) {
                    $validator->errors()->add(
                        'seuil_suspension_strikes',
                        'Le seuil de suspension doit être supérieur au seuil d’alerte.',
                    );
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'nom.required' => 'Le nom du marché est obligatoire.',
            'ville.required' => 'La ville est obligatoire.',
            'latitude.numeric' => 'La latitude doit être un nombre.',
            'latitude.between' => 'La latitude doit être comprise entre -90 et 90.',
            'latitude.required_with' => 'Renseignez la latitude avec la longitude.',
            'longitude.numeric' => 'La longitude doit être un nombre.',
            'longitude.between' => 'La longitude doit être comprise entre -180 et 180.',
            'longitude.required_with' => 'Renseignez la longitude avec la latitude.',
        ];
    }
}
