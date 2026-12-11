<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Boutique d'un marché (marche_db.boutiques).
 * marchand_id référence utilisateurs_db.utilisateurs sans clé étrangère :
 * la validation de l'affectation est applicative.
 */
class Boutique extends Model
{
    protected $table = 'boutiques';

    protected $fillable = [
        'marche_id',
        'numero',
        'nom_commerce',
        'marchand_id',
        'loyer_mensuel',
        'statut',
    ];

    protected $casts = [
        'id' => 'string',
        'marche_id' => 'string',
        'marchand_id' => 'string',
        'loyer_mensuel' => 'decimal:2',
    ];

    public function marche(): BelongsTo
    {
        return $this->belongsTo(Marche::class, 'marche_id');
    }

    public function loyers(): HasMany
    {
        return $this->hasMany(Loyer::class, 'boutique_id');
    }
}
