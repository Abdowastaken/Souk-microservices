<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaiementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'commande_id' => (string) $this->commande_id,
            'montant' => $this->montant,
            'mode' => $this->mode,
            'date_paiement' => $this->date_paiement?->format('Y-m-d'),
        ];
    }
}
