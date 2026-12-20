<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HistoriqueCommandeClientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'statut' => $this->statut,
            'acteur_role' => $this->acteur_role,
            'motif' => $this->motif,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
