<?php

namespace App\Http\Resources;

use App\Models\CommandeClient;
use App\Services\ServiceCommandesClient;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Commande client. « actions » liste ce que le lecteur peut faire maintenant
 * (calculé avec la même table de transitions que le serveur) : le frontend
 * n'affiche que ces boutons. decision_stock_requise signale au marchand la
 * marchandise à remettre en stock ou à déclarer perdue.
 *
 * @mixin CommandeClient
 */
class CommandeClientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'client_id' => (string) $this->client_id,
            'client_nom' => $this->client_nom,
            'client_prenom' => $this->client_prenom,
            'marchand_id' => (string) $this->marchand_id,
            'marchand_nom' => $this->getAttribute('marchand_nom'),
            'marche_id' => $this->marche_id,
            'marche_nom' => $this->getAttribute('marche_nom'),
            'mode_reception' => $this->mode_reception,
            'telephone_contact' => $this->telephone_contact,
            'adresse_livraison' => $this->adresse_livraison,
            'ville' => $this->ville,
            'destination_latitude' => $this->destination_latitude === null ? null : (float) $this->destination_latitude,
            'destination_longitude' => $this->destination_longitude === null ? null : (float) $this->destination_longitude,
            'note' => $this->note,
            'date_souhaitee' => $this->date_souhaitee?->format('Y-m-d'),
            'statut' => $this->statut,
            // Étape transmise par livraison (jamais la position du livreur).
            'livraison_etape' => $this->livraison_etape,
            'statut_paiement' => $this->statut_paiement,
            'sous_total' => $this->sousTotal(),
            'frais_livraison' => $this->frais_livraison,
            'montant_total' => $this->montant_total,
            'motif' => $this->motif,
            'decision_stock' => $this->decision_stock,
            'decision_stock_requise' => $this->decision_stock === 'en_attente',
            'decision_stock_le' => $this->decision_stock_le?->toIso8601String(),
            'terminee' => $this->estTerminee() && $this->decision_stock !== 'en_attente',
            'actions' => $this->actions($request),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'lignes' => LigneCommandeClientResource::collection($this->whenLoaded('lignes')),
            'historique' => HistoriqueCommandeClientResource::collection($this->whenLoaded('historique')),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function actions(Request $request): array
    {
        $role = UtilisateurConnecte::role($request);
        $moi = UtilisateurConnecte::id($request);
        /** @var CommandeClient $commande */
        $commande = $this->resource;

        $candidates = match (true) {
            $role === 'client' && $moi === (string) $commande->client_id => ['annuler_client' => 'annuler'],
            $role === 'marchand' && $moi === (string) $commande->marchand_id => [
                'accepter' => 'accepter',
                'refuser' => 'refuser',
                'preparer' => 'preparer',
                'prete' => 'prete',
                'retrait_effectue' => 'retrait_effectue',
                'annuler_marchand' => 'annuler',
            ],
            default => [],
        };

        $actions = [];

        foreach ($candidates as $transition => $nom) {
            if (ServiceCommandesClient::cible($commande, $transition) !== null) {
                $actions[] = $nom;
            }
        }

        if ($role === 'marchand' && $moi === (string) $commande->marchand_id && $commande->decision_stock === 'en_attente') {
            $actions[] = 'decision_stock';
        }

        return $actions;
    }
}
