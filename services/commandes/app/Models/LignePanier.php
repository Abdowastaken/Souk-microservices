<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne de panier (commandes_db.lignes_panier) : un stock et une quantité.
 * Jamais de prix : il est relu dans stock-ventes à chaque affichage.
 */
class LignePanier extends Model
{
    protected $table = 'lignes_panier';

    protected $fillable = [
        'panier_id',
        'stock_id',
        'quantite_kg',
    ];

    protected $casts = [
        'id' => 'string',
        'panier_id' => 'string',
        'stock_id' => 'string',
        'quantite_kg' => 'decimal:3',
    ];

    public function panier(): BelongsTo
    {
        return $this->belongsTo(Panier::class, 'panier_id');
    }
}
