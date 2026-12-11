<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mouvement de stock (stock_ventes_db.mouvements_stock).
 * quantite_kg positive = entrée, négative = sortie.
 */
class MouvementStock extends Model
{
    protected $table = 'mouvements_stock';

    public $timestamps = false;

    protected $fillable = [
        'stock_id',
        'type',
        'quantite_kg',
        'reference_type',
        'reference_id',
        'motif',
    ];

    protected $casts = [
        'id' => 'string',
        'stock_id' => 'string',
        'quantite_kg' => 'decimal:3',
        'reference_id' => 'string',
        'created_at' => 'datetime',
    ];

    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class, 'stock_id');
    }
}
