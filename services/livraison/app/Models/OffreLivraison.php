<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Offre de course envoyée à UN livreur (livraison_db.offres_livraison).
 * envoyee -> acceptee | refusee | expiree | annulee.
 * `tour` : tour de recherche de la mission ; une relance du marchand ouvre un
 * nouveau tour, où un livreur déjà sollicité peut recevoir une nouvelle offre.
 */
class OffreLivraison extends Model
{
    protected $table = 'offres_livraison';

    public $timestamps = false;

    protected $fillable = [
        'livraison_id',
        'livreur_id',
        'tour',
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
        'tour' => 'integer',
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
