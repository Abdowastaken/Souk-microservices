<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Représentation publique d'un compte. Le CIN, son hash et le mot de passe ne
 * sortent jamais de la base.
 */
class UtilisateurResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'nom' => $this->nom,
            'prenom' => $this->prenom,
            'date_naissance' => $this->date_naissance?->format('Y-m-d'),
            'sexe' => $this->sexe,
            'telephone' => $this->telephone,
            'email' => $this->email,
            'adresse' => $this->adresse,
            'ville' => $this->ville,
            'role' => $this->role,
            'marche_id' => $this->marche_id === null ? null : (string) $this->marche_id,
            'statut' => $this->statut,
            'derniere_connexion' => $this->derniere_connexion?->toIso8601String(),
            'cree_le' => $this->created_at?->toIso8601String(),
            'fournisseur' => $this->whenLoaded(
                'fournisseur',
                fn () => $this->fournisseur ? new FournisseurResource($this->fournisseur) : null,
            ),
            'livreur' => $this->whenLoaded(
                'livreur',
                fn () => $this->livreur ? new LivreurResource($this->livreur) : null,
            ),
            'client' => $this->whenLoaded(
                'client',
                fn () => $this->client ? new ClientResource($this->client) : null,
            ),
        ];
    }
}
