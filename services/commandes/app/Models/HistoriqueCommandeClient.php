<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Une transition d'une commande client (timeline). acteur_id NULL : système.
 */
class HistoriqueCommandeClient extends Model
{
    protected $table = 'commandes_client_historique';

    public const UPDATED_AT = null;

    protected $fillable = [
        'commande_client_id',
        'statut',
        'acteur_id',
        'acteur_role',
        'motif',
    ];

    protected $casts = [
        'id' => 'string',
        'commande_client_id' => 'string',
        'acteur_id' => 'string',
        'created_at' => 'datetime',
    ];
}
