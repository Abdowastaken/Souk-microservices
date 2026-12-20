<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Offres visibles sans compte : actives, non épuisées, et dont le
     * fournisseur n'apparaît pas dans fournisseurs_bloques. Un visiteur n'a
     * pas de marché : tout blocage (global ou propre à un marché) l'exclut.
     */
    public function scopeVisiblesAuPublic(Builder $requete): Builder
    {
        return $requete
            ->where('offres.statut', 'active')
            ->where('offres.quantite_disponible_kg', '>', 0)
            ->whereNotExists(function ($bloques) {
                $bloques->selectRaw('1')
                    ->from('fournisseurs_bloques')
                    ->whereColumn('fournisseurs_bloques.fournisseur_id', 'offres.fournisseur_id');
            });
    }
}
