<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'utilisateur_id' => (string) $this->utilisateur_id,
            'quartier' => $this->quartier,
            'profession' => $this->profession,
            'taille_foyer' => $this->taille_foyer,
            'mode_reception_prefere' => $this->mode_reception_prefere,
            'canal_decouverte' => $this->canal_decouverte,
            'consentement_donnees' => (bool) $this->consentement_donnees,
            'date_consentement' => $this->date_consentement?->toIso8601String(),
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
