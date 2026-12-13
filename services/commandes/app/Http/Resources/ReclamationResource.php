<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReclamationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'commande_id' => (string) $this->commande_id,
            'motif' => $this->motif,
            'description' => $this->description,
            'poids_attendu_kg' => $this->poids_attendu_kg,
            'poids_recu_kg' => $this->poids_recu_kg,
            'ecart_pct' => $this->ecart_pct,
            'photo_url' => $this->photo_url,
            'statut' => $this->statut,
            'reponse_fournisseur' => $this->reponse_fournisseur,
            'traitee_par' => $this->traitee_par === null ? null : (string) $this->traitee_par,
            'created_at' => $this->created_at?->toIso8601String(),
            'strike' => $this->whenLoaded('strike', fn () => new StrikeResource($this->strike)),
        ];
    }
}
