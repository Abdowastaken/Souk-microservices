<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Produit référencé au catalogue (catalogue_db.produits).
 * Table sans timestamps dans le schéma.
 */
class Produit extends Model
{
    protected $table = 'produits';

    public $timestamps = false;

    protected $fillable = [
        'nom',
        'categorie',
        'actif',
    ];

    protected $casts = [
        'id' => 'string',
        'actif' => 'boolean',
    ];

    public function offres(): HasMany
    {
        return $this->hasMany(Offre::class, 'produit_id');
    }
}
