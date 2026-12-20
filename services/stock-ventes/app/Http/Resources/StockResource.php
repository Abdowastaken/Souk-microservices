<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'marchand_id' => (string) $this->marchand_id,
            'marche_id' => $this->marche_id,
            'produit_id' => (string) $this->produit_id,
            'produit_nom' => $this->produit_nom,
            'quantite_kg' => $this->quantite_kg,
            'prix_vente_kg' => $this->prix_vente_kg,
            'seuil_alerte_kg' => $this->seuil_alerte_kg,
            'sous_seuil' => $this->sousSeuil(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
