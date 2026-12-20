<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Offre de course envoyée à UN livreur (livraison_db.offres_livraison).
 * envoyee -> acceptee | refusee | expiree | annulee.
 */
class OffreLivraison extends Model
{
    protected $table = 'offres_livraison';

    public $timestamps = false;

    protected $fillable = [
        'livraison_id',
        'livreur_id',
        'rang',
        'distance_m',
        'statut',
        'envoyee_le',
        'expire_le',
        'repondue_le',
    ];

    protected $casts = [
        'id' => 'string',
        'livraison_id' => 'string',
        'livreur_id' => 'string',
        'rang' => 'integer',
        'distance_m' => 'integer',
        'envoyee_le' => 'datetime',
        'expire_le' => 'datetime',
        'repondue_le' => 'datetime',
    ];

    /**
     * @return BelongsTo<Livraison, $this>
     */
    public function livraison(): BelongsTo
    {
        return $this->belongsTo(Livraison::class, 'livraison_id');
    }
}
