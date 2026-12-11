<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LivraisonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'commande_id' => (string) $this->commande_id,
            'mode' => $this->mode,
            'adresse' => $this->adresse,
            'date_prevue' => $this->date_prevue?->format('Y-m-d'),
            'date_reelle' => $this->date_reelle?->format('Y-m-d'),
            'statut' => $this->statut,
        ];
    }
}
