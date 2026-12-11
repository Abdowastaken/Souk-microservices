<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Réservation de stock d'une offre par une commande (catalogue_db.reservations).
 * commande_id référence commandes_db.commandes : BIGINT simple, sans FK.
 */
class Reservation extends Model
{
    protected $table = 'reservations';

    public const UPDATED_AT = null;

    protected $fillable = [
        'offre_id',
        'commande_id',
        'quantite_kg',
        'statut',
    ];

    protected $casts = [
        'id' => 'string',
        'offre_id' => 'string',
        'commande_id' => 'string',
        'quantite_kg' => 'decimal:3',
    ];

    public function offre(): BelongsTo
    {
        return $this->belongsTo(Offre::class, 'offre_id');
    }
}
