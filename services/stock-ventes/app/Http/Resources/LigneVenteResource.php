<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LigneVenteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'vente_id' => (string) $this->vente_id,
            'stock_id' => (string) $this->stock_id,
            'quantite_kg' => $this->quantite_kg,
            'prix_kg' => $this->prix_kg,
            'montant_ligne' => $this->montantLigne(),
            'stock' => $this->whenLoaded('stock', fn () => new StockResource($this->stock)),
        ];
    }
}
