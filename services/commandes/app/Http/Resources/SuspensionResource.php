<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SuspensionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'fournisseur_id' => (string) $this->fournisseur_id,
            'marche_id' => $this->marche_id === null ? null : (string) $this->marche_id,
            'decide_par' => (string) $this->decide_par,
            'motif' => $this->motif,
            'date_debut' => $this->date_debut?->toIso8601String(),
            'date_fin' => $this->date_fin?->toIso8601String(),
            'statut' => $this->statut,
        ];
    }
}
