<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fournisseur bloqué pour un marché (catalogue_db.fournisseurs_bloques).
 * marche_id NULL = blocage global (suspension par un admin).
 */
class FournisseurBloque extends Model
{
    protected $table = 'fournisseurs_bloques';

    public const UPDATED_AT = null;

    protected $fillable = [
        'fournisseur_id',
        'marche_id',
    ];

    protected $casts = [
        'id' => 'string',
        'fournisseur_id' => 'string',
        'marche_id' => 'string',
    ];
}
