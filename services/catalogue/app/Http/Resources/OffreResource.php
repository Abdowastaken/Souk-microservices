<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OffreResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'fournisseur_id' => (string) $this->fournisseur_id,
            'produit_id' => (string) $this->produit_id,
            'quantite_disponible_kg' => $this->quantite_disponible_kg,
            'quantite_min_kg' => $this->quantite_min_kg,
            'prix_kg' => $this->prix_kg,
            'qualite' => $this->qualite,
            'date_publication' => $this->date_publication?->toIso8601String(),
            'date_disponibilite' => $this->date_disponibilite?->format('Y-m-d'),
            'statut' => $this->statut,
            'produit' => $this->whenLoaded('produit', fn () => new ProduitResource($this->produit)),
        ];
    }
}
