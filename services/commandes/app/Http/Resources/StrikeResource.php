<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StrikeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'fournisseur_id' => (string) $this->fournisseur_id,
            'marche_id' => (string) $this->marche_id,
            'reclamation_id' => (string) $this->reclamation_id,
            'date_strike' => $this->date_strike?->format('Y-m-d'),
            'date_expiration' => $this->date_expiration?->format('Y-m-d'),
            'statut' => $this->statut,
        ];
    }
}
