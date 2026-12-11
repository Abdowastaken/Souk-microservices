<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LigneCommandeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'commande_id' => (string) $this->commande_id,
            'offre_id' => (string) $this->offre_id,
            'produit_id' => (string) $this->produit_id,
            'produit_nom' => $this->produit_nom,
            'quantite_kg' => $this->quantite_kg,
            'prix_kg' => $this->prix_kg,
            'quantite_recue_kg' => $this->quantite_recue_kg,
            'montant_ligne' => $this->montantLigne(),
        ];
    }
}
