<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Panier d'un client (commandes_db.paniers) : un seul panier par client.
 * Il ne contient que des offres et des quantités ; les prix sont lus dans
 * catalogue à chaque affichage.
 */
class Panier extends Model
{
    protected $table = 'paniers';

    protected $fillable = [
        'client_id',
    ];

    protected $casts = [
        'id' => 'string',
        'client_id' => 'string',
    ];

    public function lignes(): HasMany
    {
        return $this->hasMany(LignePanier::class, 'panier_id')->orderBy('id');
    }
}
