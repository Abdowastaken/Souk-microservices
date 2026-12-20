<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReservationClientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'stock_id' => (string) $this->stock_id,
            'produit_id' => $this->stock?->produit_id,
            'produit_nom' => $this->stock?->produit_nom,
            'quantite_kg' => $this->quantite_kg,
            'statut' => $this->statut,
        ];
    }
}
