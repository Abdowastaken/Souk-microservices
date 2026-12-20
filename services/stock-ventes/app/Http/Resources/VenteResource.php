<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VenteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'marchand_id' => (string) $this->marchand_id,
            'total' => $this->total,
            'statut' => $this->statut,
            'canal' => $this->canal ?? 'caisse',
            'commande_client_id' => $this->commande_client_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'confirmee_le' => $this->confirmee_le?->toIso8601String(),
            'lignes' => LigneVenteResource::collection($this->whenLoaded('lignes')),
        ];
    }
}
