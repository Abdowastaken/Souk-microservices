<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Table d'idempotence (catalogue_db.evenements_traites).
 * L'insertion de evenement_id et l'effet métier partagent la même transaction :
 * un message rejoué est ignoré et acquitté.
 */
class EvenementTraite extends Model
{
    protected $table = 'evenements_traites';

    protected $primaryKey = 'evenement_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'evenement_id',
    ];
}
