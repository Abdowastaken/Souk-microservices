<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LivraisonHistoriqueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'livraison_id' => (string) $this->livraison_id,
            'ancien_statut' => $this->ancien_statut,
            'nouveau_statut' => $this->nouveau_statut,
            'commentaire' => $this->commentaire,
            'acteur_id' => $this->acteur_id === null ? null : (string) $this->acteur_id,
            'acteur_role' => $this->acteur_role,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
