<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Produit en vente chez un marchand, pour les visiteurs et les clients.
 * Aucune donnée personnelle : ni nom, ni téléphone du marchand, ni seuil
 * d'alerte ni historique de stock.
 *
 * La catégorie vient du catalogue (attribut « categorie » posé par le
 * contrôleur) ; null si le catalogue ne connaît pas le produit.
 */
class StockPublicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'stock_id' => (string) $this->id,
            'produit_id' => (string) $this->produit_id,
            'produit_nom' => $this->produit_nom,
            'categorie' => $this->getAttribute('categorie'),
            'marchand_id' => (string) $this->marchand_id,
            'marche_id' => $this->marche_id,
            'prix_vente_kg' => $this->prix_vente_kg,
            'quantite_disponible_kg' => $this->quantite_kg,
        ];
    }
}
