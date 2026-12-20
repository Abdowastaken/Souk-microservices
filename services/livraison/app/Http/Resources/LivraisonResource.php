<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LivraisonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'commande_id' => (string) $this->commande_id,
            'client_id' => (string) $this->client_id,
            'client_nom' => $this->client_nom,
            'client_prenom' => $this->client_prenom,
            'marchand_id' => (string) $this->marchand_id,
            'marche_id' => $this->marche_id === null ? null : (string) $this->marche_id,
            'livreur_id' => $this->livreur_id === null ? null : (string) $this->livreur_id,
            'mode_livraison' => $this->mode_livraison,
            'adresse' => $this->adresse,
            'ville' => $this->ville,
            'telephone_client' => $this->telephone_client,
            'date_souhaitee' => $this->date_souhaitee?->toDateString(),
            'date_reelle' => $this->date_reelle?->toDateString(),
            'montant_total' => $this->montant_total === null ? null : (string) $this->montant_total,
            'lignes_json' => $this->lignes_json,
            'lignes' => $this->lignes_json ?? [],
            'statut' => $this->statut,
            'motif_echec' => $this->motif_echec,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'historique' => LivraisonHistoriqueResource::collection($this->whenLoaded('historique')),
        ];
    }
}
