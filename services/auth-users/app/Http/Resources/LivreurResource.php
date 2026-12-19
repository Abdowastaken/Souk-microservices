<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LivreurResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'utilisateur_id' => (string) $this->utilisateur_id,
            'type_vehicule' => $this->type_vehicule,
            'zone_livraison' => $this->zone_livraison,
            'statut_validation' => $this->statut_validation,
            'valide_par' => $this->valide_par === null ? null : (string) $this->valide_par,
            'date_validation' => $this->date_validation?->toIso8601String(),
            'motif_refus' => $this->motif_refus,
            'cree_le' => $this->created_at?->toIso8601String(),
            'utilisateur' => $this->whenLoaded('utilisateur', fn () => new UtilisateurResource($this->utilisateur)),
        ];
    }
}
