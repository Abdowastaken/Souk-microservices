<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Événement déjà traité (commandes_db.evenements_traites).
 * La clé primaire evenement_id assure l’idempotence du consommateur
 * (livraison.livree, livraison.echouee). Repris de b70cf22.
 */
class EvenementTraite extends Model
{
    protected $table = 'evenements_traites';

    public $timestamps = false;

    protected $primaryKey = 'evenement_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'evenement_id',
    ];
}
