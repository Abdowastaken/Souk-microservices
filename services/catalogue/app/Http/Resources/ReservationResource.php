<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReservationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'offre_id' => (string) $this->offre_id,
            'commande_id' => (string) $this->commande_id,
            'quantite_kg' => $this->quantite_kg,
            'statut' => $this->statut,
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
