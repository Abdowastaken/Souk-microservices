<?php

namespace App\Http\Resources;

use App\Models\Livraison;
use App\Services\DispatchLivraison;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Mission de livraison.
 *
 * Confidentialité :
 *  - nom, téléphone, adresse, note et destination GPS du client : seulement
 *    pour le livreur ASSIGNÉ (donc après acceptation), le client concerné, le
 *    marchand concerné et l'admin ;
 *  - prénom et téléphone du livreur : marchand concerné, livreur lui-même et
 *    admin, après acceptation ;
 *  - la position GPS du livreur n'est jamais exposée ici.
 *
 * @mixin Livraison
 */
class LivraisonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Livraison $livraison */
        $livraison = $this->resource;
        $client = self::voitDonneesClient($request, $livraison);
        $livreur = self::voitLivreur($request, $livraison);

        return [
            'id' => (string) $this->id,
            'commande_id' => (string) $this->commande_id,
            'client_id' => (string) $this->client_id,
            'client_nom' => $client ? $this->client_nom : null,
            'client_prenom' => $client ? $this->client_prenom : null,
            'marchand_id' => (string) $this->marchand_id,
            'marche_id' => $this->marche_id === null ? null : (string) $this->marche_id,
            'marche_nom' => $this->marche_nom,
            'depart_latitude' => $this->depart_latitude,
            'depart_longitude' => $this->depart_longitude,
            'livreur_id' => $this->livreur_id === null ? null : (string) $this->livreur_id,
            'livreur' => $livreur && $this->livreur_id !== null ? [
                'prenom' => $this->livreur_prenom,
                'telephone' => $this->livreur_telephone,
            ] : null,
            'mode_livraison' => $this->mode_livraison,
            'adresse' => $client ? $this->adresse : null,
            'ville' => $this->ville,
            'destination_latitude' => $client ? $this->destination_latitude : null,
            'destination_longitude' => $client ? $this->destination_longitude : null,
            'distance_marche_client_m' => DispatchLivraison::distanceMarcheClient($livraison),
            'telephone_client' => $client ? $this->telephone_client : null,
            'note_client' => $client ? $this->note_client : null,
            'date_souhaitee' => $this->date_souhaitee?->toDateString(),
            'date_reelle' => $this->date_reelle?->toDateString(),
            'montant_total' => $this->montant_total === null ? null : (string) $this->montant_total,
            'frais_livraison' => $this->frais_livraison === null ? null : (string) $this->frais_livraison,
            'lignes_json' => $this->lignes_json,
            'lignes' => $this->lignes_json ?? [],
            'statut' => $this->statut,
            'etape' => $livraison->etape(),
            'motif_echec' => $this->motif_echec,
            'sans_livreur_le' => $this->sans_livreur_le?->toIso8601String(),
            'recuperee_le' => $this->recuperee_le?->toIso8601String(),
            'arrivee_le' => $this->arrivee_le?->toIso8601String(),
            'annulation_client_absent_possible_le' => $livraison->annulationClientAbsentPossibleLe()?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'historique' => LivraisonHistoriqueResource::collection($this->whenLoaded('historique')),
        ];
    }

    public static function voitDonneesClient(Request $request, Livraison $livraison): bool
    {
        $role = UtilisateurConnecte::role($request);
        $id = UtilisateurConnecte::id($request);

        return match ($role) {
            'admin' => true,
            'client' => (string) $livraison->client_id === $id,
            'marchand' => (string) $livraison->marchand_id === $id,
            'livreur' => $livraison->livreur_id !== null && (string) $livraison->livreur_id === $id,
            default => false,
        };
    }

    public static function voitLivreur(Request $request, Livraison $livraison): bool
    {
        $role = UtilisateurConnecte::role($request);
        $id = UtilisateurConnecte::id($request);

        return match ($role) {
            'admin' => true,
            'marchand' => (string) $livraison->marchand_id === $id,
            'livreur' => (string) $livraison->livreur_id === $id,
            default => false,
        };
    }
}
