<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Suspension d'un fournisseur (commandes_db.suspensions).
 * marche_id NULL = suspension globale décidée par un admin.
 */
class Suspension extends Model
{
    protected $table = 'suspensions';

    public $timestamps = false;

    protected $fillable = [
        'fournisseur_id',
        'marche_id',
        'decide_par',
        'motif',
        'date_debut',
        'date_fin',
        'statut',
    ];

    protected $casts = [
        'id' => 'string',
        'fournisseur_id' => 'string',
        'marche_id' => 'string',
        'decide_par' => 'string',
        'date_debut' => 'datetime',
        'date_fin' => 'datetime',
    ];
}
