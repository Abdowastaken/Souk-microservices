<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LigneCommandeClientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'stock_id' => (string) $this->stock_id,
            'produit_id' => (string) $this->produit_id,
            'produit_nom' => $this->produit_nom,
            'quantite_kg' => $this->quantite_kg,
            'prix_kg' => $this->prix_kg,
            'sous_total' => $this->sousTotal(),
        ];
    }
}
