<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Marché (marche_db.marches).
 * Les règles de tolérance et de strikes sont consultables par commandes.
 */
class Marche extends Model
{
    protected $table = 'marches';

    protected $fillable = [
        'nom',
        'ville',
        'adresse',
        'latitude',
        'longitude',
        'responsable_id',
        'tolerance_poids_pct',
        'seuil_alerte_strikes',
        'seuil_suspension_strikes',
        'duree_strike_mois',
        'statut',
    ];

    protected $casts = [
        'id' => 'string',
        'responsable_id' => 'string',
        'latitude' => 'decimal:6',
        'longitude' => 'decimal:6',
        'tolerance_poids_pct' => 'decimal:2',
        'seuil_alerte_strikes' => 'integer',
        'seuil_suspension_strikes' => 'integer',
        'duree_strike_mois' => 'integer',
    ];

    public function abonnements(): HasMany
    {
        return $this->hasMany(Abonnement::class, 'marche_id');
    }

    public function boutiques(): HasMany
    {
        return $this->hasMany(Boutique::class, 'marche_id');
    }
}
