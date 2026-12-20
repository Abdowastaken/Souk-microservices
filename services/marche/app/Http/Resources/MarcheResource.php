<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarcheResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'nom' => $this->nom,
            'ville' => $this->ville,
            'adresse' => $this->adresse,
            'latitude' => $this->latitude === null ? null : (float) $this->latitude,
            'longitude' => $this->longitude === null ? null : (float) $this->longitude,
            'responsable_id' => $this->responsable_id === null ? null : (string) $this->responsable_id,
            'tolerance_poids_pct' => $this->tolerance_poids_pct,
            'seuil_alerte_strikes' => $this->seuil_alerte_strikes,
            'seuil_suspension_strikes' => $this->seuil_suspension_strikes,
            'duree_strike_mois' => $this->duree_strike_mois,
            'statut' => $this->statut,
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
