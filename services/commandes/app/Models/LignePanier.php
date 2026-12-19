<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'un panier (commandes_db.lignes_panier) : une offre et une quantité.
 */
class LignePanier extends Model
{
    protected $table = 'lignes_panier';

    protected $fillable = [
        'panier_id',
        'offre_id',
        'quantite_kg',
    ];

    protected $casts = [
        'id' => 'string',
        'panier_id' => 'string',
        'offre_id' => 'string',
        'quantite_kg' => 'decimal:3',
    ];

    public function panier(): BelongsTo
    {
        return $this->belongsTo(Panier::class, 'panier_id');
    }
}
