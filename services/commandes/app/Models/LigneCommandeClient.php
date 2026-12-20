<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ligne d'une commande client : nom et prix copiés à la validation.
 */
class LigneCommandeClient extends Model
{
    protected $table = 'lignes_commande_client';

    public $timestamps = false;

    protected $fillable = [
        'commande_client_id',
        'stock_id',
        'produit_id',
        'produit_nom',
        'quantite_kg',
        'prix_kg',
    ];

    protected $casts = [
        'id' => 'string',
        'commande_client_id' => 'string',
        'stock_id' => 'string',
        'produit_id' => 'string',
        'quantite_kg' => 'decimal:3',
        'prix_kg' => 'decimal:2',
    ];

    public function sousTotal(): string
    {
        return bcmul((string) $this->quantite_kg, (string) $this->prix_kg, 2);
    }
}
