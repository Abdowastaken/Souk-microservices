<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BoutiqueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'marche_id' => (string) $this->marche_id,
            'numero' => $this->numero,
            'nom_commerce' => $this->nom_commerce,
            'marchand_id' => $this->marchand_id === null ? null : (string) $this->marchand_id,
            'loyer_mensuel' => $this->loyer_mensuel,
            'statut' => $this->statut,
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
