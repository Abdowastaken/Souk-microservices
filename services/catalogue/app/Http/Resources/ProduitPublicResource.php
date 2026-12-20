<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Produit du catalogue public, avec les agrégats de ses offres visibles
 * (nombre_offres, prix_min, prix_moyen, prix_max calculés en SQL).
 * Aucune donnée fournisseur n'est exposée.
 */
class ProduitPublicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'nom' => $this->nom,
            'categorie' => $this->categorie,
            'nombre_offres' => (int) ($this->nombre_offres ?? 0),
            'prix_kg' => [
                'min' => self::prix($this->prix_min),
                'moyen' => self::prix($this->prix_moyen),
                'max' => self::prix($this->prix_max),
            ],
            'offres' => OffrePublicResource::collection($this->whenLoaded('offres')),
        ];
    }

    private static function prix(mixed $valeur): ?string
    {
        return $valeur === null ? null : number_format((float) $valeur, 2, '.', '');
    }
}
