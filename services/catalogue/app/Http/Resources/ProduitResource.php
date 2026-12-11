<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProduitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'nom' => $this->nom,
            'categorie' => $this->categorie,
            'actif' => (bool) $this->actif,
        ];
    }
}
