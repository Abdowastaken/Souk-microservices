<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Abonnement mensuel d'un marché (marche_db.abonnements).
 * Pas de updated_at dans le schéma : seule created_at existe.
 */
class Abonnement extends Model
{
    protected $table = 'abonnements';

    public const UPDATED_AT = null;

    protected $fillable = [
        'marche_id',
        'montant',
        'date_debut',
        'date_fin',
        'statut',
    ];

    protected $casts = [
        'id' => 'string',
        'marche_id' => 'string',
        'montant' => 'decimal:2',
        'date_debut' => 'date:Y-m-d',
        'date_fin' => 'date:Y-m-d',
    ];

    public function marche(): BelongsTo
    {
        return $this->belongsTo(Marche::class, 'marche_id');
    }
}
