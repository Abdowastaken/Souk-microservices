<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Produit en vente chez un marchand, pour les visiteurs et les clients.
 * Le nom d'affichage du marchand (prénom et nom) et celui du marché sont des
 * compléments fournis par les services propriétaires ; aucune autre donnée
 * personnelle (téléphone, CIN, email), ni seuil d'alerte ni historique de
 * stock.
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
            'marchand_nom' => $this->getAttribute('marchand_nom'),
            'marche_id' => $this->marche_id,
            'marche_nom' => $this->getAttribute('marche_nom'),
            'prix_vente_kg' => $this->prix_vente_kg,
            'quantite_disponible_kg' => $this->quantite_kg,
        ];
    }
}
