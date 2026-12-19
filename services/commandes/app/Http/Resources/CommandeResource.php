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
            'marchand_id' => $this->marchand_id !== null ? (string) $this->marchand_id : null,
            'client_id' => $this->client_id !== null ? (string) $this->client_id : null,
            'fournisseur_id' => (string) $this->fournisseur_id,
            'marche_id' => $this->marche_id !== null ? (string) $this->marche_id : null,
            'mode_livraison' => $this->mode_livraison,
            'adresse_livraison' => $this->adresse_livraison,
            'telephone_contact' => $this->telephone_contact,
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
