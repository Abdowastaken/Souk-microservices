<?php

namespace App\Http\Resources;

use App\Models\OffreLivraison;
use App\Services\DispatchLivraison;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Offre montrée au livreur sollicité AVANT acceptation : marché, distances,
 * frais, quantité. Aucune donnée du client (ni nom, ni téléphone, ni adresse,
 * ni destination GPS).
 *
 * @mixin OffreLivraison
 */
class OffreLivraisonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var OffreLivraison $offre */
        $offre = $this->resource;
        $livraison = $offre->livraison;
        $lignes = $livraison?->lignes_json ?? [];

        return [
            'id' => (string) $offre->id,
            'livraison_id' => (string) $offre->livraison_id,
            'statut' => $offre->statut,
            'tour' => $offre->tour,
            'rang' => $offre->rang,
            'envoyee_le' => $offre->envoyee_le?->toIso8601String(),
            'expire_le' => $offre->expire_le?->toIso8601String(),
            'delai_s' => (int) config('livraison.delai_offre_s'),
            'maintenant' => now()->toIso8601String(),
            'marche_nom' => $livraison?->marche_nom,
            'depart_latitude' => $livraison?->depart_latitude,
            'depart_longitude' => $livraison?->depart_longitude,
            'ville' => $livraison?->ville,
            'distance_livreur_marche_m' => $offre->distance_m,
            'distance_marche_client_m' => $livraison === null ? null : DispatchLivraison::distanceMarcheClient($livraison),
            'frais_livraison' => $livraison?->frais_livraison === null ? null : (string) $livraison->frais_livraison,
            'nombre_articles' => count($lignes),
            'poids_total_kg' => array_reduce($lignes, fn (float $total, $ligne) => $total + (float) ($ligne['quantite_kg'] ?? 0), 0.0),
        ];
    }
}
