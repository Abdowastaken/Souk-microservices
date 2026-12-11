<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoyerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'boutique_id' => (string) $this->boutique_id,
            'mois' => $this->mois?->format('Y-m-d'),
            'montant' => $this->montant,
            'statut' => $this->statut,
            'date_paiement' => $this->date_paiement?->format('Y-m-d'),
            'boutique' => $this->whenLoaded('boutique', fn () => new BoutiqueResource($this->boutique)),
        ];
    }
}
