<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Offre vue sans compte. Ni fournisseur_id ni donnée du fournisseur :
 * uniquement ce qu'un visiteur a besoin de comparer.
 */
class OffrePublicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'qualite' => $this->qualite,
            'prix_kg' => $this->prix_kg,
            'quantite_disponible_kg' => $this->quantite_disponible_kg,
            'quantite_min_kg' => $this->quantite_min_kg,
            'date_disponibilite' => $this->date_disponibilite?->format('Y-m-d'),
        ];
    }
}
