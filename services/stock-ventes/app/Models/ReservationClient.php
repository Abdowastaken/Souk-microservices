<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quantité sortie du stock pour une commande client
 * (stock_ventes_db.reservations_client). Le statut dit ce qu'elle est
 * devenue : reservee, liberee (remise en vente), perdue ou vendue.
 */
class ReservationClient extends Model
{
    protected $table = 'reservations_client';

    protected $fillable = [
        'commande_client_id',
        'marchand_id',
        'stock_id',
        'quantite_kg',
        'statut',
    ];

    protected $casts = [
        'id' => 'string',
        'commande_client_id' => 'string',
        'marchand_id' => 'string',
        'stock_id' => 'string',
        'quantite_kg' => 'decimal:3',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class, 'stock_id');
    }
}
