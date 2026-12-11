<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Strike d'un fournisseur sur un marché (commandes_db.strikes).
 * Unicité par réclamation : au plus un strike par commande litigieuse.
 */
class Strike extends Model
{
    protected $table = 'strikes';

    public $timestamps = false;

    protected $fillable = [
        'fournisseur_id',
        'marche_id',
        'reclamation_id',
        'date_strike',
        'date_expiration',
        'statut',
    ];

    protected $casts = [
        'id' => 'string',
        'fournisseur_id' => 'string',
        'marche_id' => 'string',
        'reclamation_id' => 'string',
        'date_strike' => 'date:Y-m-d',
        'date_expiration' => 'date:Y-m-d',
    ];

    public function reclamation(): BelongsTo
    {
        return $this->belongsTo(Reclamation::class, 'reclamation_id');
    }
}
