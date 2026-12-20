<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'historique d'une livraison (livraison_db.livraison_historique).
 * Chaque transition de statut est tracée avec son acteur.
 */
class LivraisonHistorique extends Model
{
    protected $table = 'livraison_historique';

    public const UPDATED_AT = null;

    protected $fillable = [
        'livraison_id',
        'ancien_statut',
        'nouveau_statut',
        'commentaire',
        'acteur_id',
        'acteur_role',
    ];

    protected $casts = [
        'id' => 'string',
        'livraison_id' => 'string',
        'acteur_id' => 'string',
        'created_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Livraison, $this>
     */
    public function livraison(): BelongsTo
    {
        return $this->belongsTo(Livraison::class, 'livraison_id');
    }
}
