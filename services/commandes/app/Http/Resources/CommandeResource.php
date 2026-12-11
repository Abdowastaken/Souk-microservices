<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommandeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'marchand_id' => (string) $this->marchand_id,
            'fournisseur_id' => (string) $this->fournisseur_id,
            'marche_id' => (string) $this->marche_id,
            'mode_livraison' => $this->mode_livraison,
            'date_souhaitee' => $this->date_souhaitee?->format('Y-m-d'),
            'statut' => $this->statut,
            'statut_paiement' => $this->statut_paiement,
            'montant_total' => $this->montant_total,
            'montant_paye' => $this->montantPaye(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'lignes' => LigneCommandeResource::collection($this->whenLoaded('lignes')),
            'livraison' => $this->whenLoaded('livraison', fn () => new LivraisonResource($this->livraison)),
            'paiements' => PaiementResource::collection($this->whenLoaded('paiements')),
            'reclamations' => ReclamationResource::collection($this->whenLoaded('reclamations')),
        ];
    }
}
