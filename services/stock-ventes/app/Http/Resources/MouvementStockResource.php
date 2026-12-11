<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MouvementStockResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'stock_id' => (string) $this->stock_id,
            'type' => $this->type,
            'quantite_kg' => $this->quantite_kg,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id === null ? null : (string) $this->reference_id,
            'motif' => $this->motif,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
