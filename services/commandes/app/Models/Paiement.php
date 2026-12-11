<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paiement partiel ou total d'une commande (commandes_db.paiements).
 */
class Paiement extends Model
{
    protected $table = 'paiements';

    public $timestamps = false;

    protected $fillable = [
        'commande_id',
        'montant',
        'mode',
        'date_paiement',
    ];

    protected $casts = [
        'id' => 'string',
        'commande_id' => 'string',
        'montant' => 'decimal:2',
        'date_paiement' => 'date:Y-m-d',
    ];

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class, 'commande_id');
    }
}
