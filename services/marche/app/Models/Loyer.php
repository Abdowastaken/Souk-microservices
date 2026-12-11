<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Loyer mensuel d'une boutique (marche_db.loyers).
 * Un seul loyer par boutique et par mois (uq_loyers_boutique_mois).
 * La table ne porte ni created_at ni updated_at.
 */
class Loyer extends Model
{
    protected $table = 'loyers';

    public $timestamps = false;

    protected $fillable = [
        'boutique_id',
        'mois',
        'montant',
        'statut',
        'date_paiement',
    ];

    protected $casts = [
        'id' => 'string',
        'boutique_id' => 'string',
        'mois' => 'date:Y-m-d',
        'montant' => 'decimal:2',
        'date_paiement' => 'date:Y-m-d',
    ];

    public function boutique(): BelongsTo
    {
        return $this->belongsTo(Boutique::class, 'boutique_id');
    }
}
