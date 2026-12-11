<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Offre d'un fournisseur (catalogue_db.offres).
 * fournisseur_id référence utilisateurs_db.fournisseurs : BIGINT simple,
 * validé auprès d'auth-users avant toute publication.
 */
class Offre extends Model
{
    protected $table = 'offres';

    protected $fillable = [
        'fournisseur_id',
        'produit_id',
        'quantite_disponible_kg',
        'quantite_min_kg',
        'prix_kg',
        'qualite',
        'date_publication',
        'date_disponibilite',
        'statut',
    ];

    protected $casts = [
        'id' => 'string',
        'fournisseur_id' => 'string',
        'produit_id' => 'string',
        'quantite_disponible_kg' => 'decimal:3',
        'quantite_min_kg' => 'decimal:3',
        'prix_kg' => 'decimal:2',
        'date_publication' => 'datetime',
        'date_disponibilite' => 'date:Y-m-d',
    ];

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class, 'produit_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'offre_id');
    }
}
