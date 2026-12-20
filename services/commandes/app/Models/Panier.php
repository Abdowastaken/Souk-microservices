<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Panier d'un client (commandes_db.paniers) : un seul par client, un seul
 * marchand à la fois (marchand_id, NULL quand le panier est vide).
 * Repris de b70cf22 et adapté au stock des marchands.
 */
class Panier extends Model
{
    protected $table = 'paniers';

    protected $fillable = [
        'client_id',
        'marchand_id',
    ];

    protected $casts = [
        'id' => 'string',
        'client_id' => 'string',
        'marchand_id' => 'string',
    ];

    public function lignes(): HasMany
    {
        return $this->hasMany(LignePanier::class, 'panier_id')->orderBy('id');
    }
}
