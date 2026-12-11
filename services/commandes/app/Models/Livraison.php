<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Livraison d'une commande (commandes_db.livraisons) : une par commande.
 */
class Livraison extends Model
{
    protected $table = 'livraisons';

    public $timestamps = false;

    protected $fillable = [
        'commande_id',
        'mode',
        'adresse',
        'date_prevue',
        'date_reelle',
        'statut',
    ];

    protected $casts = [
        'id' => 'string',
        'commande_id' => 'string',
        'date_prevue' => 'date:Y-m-d',
        'date_reelle' => 'date:Y-m-d',
    ];

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class, 'commande_id');
    }
}
