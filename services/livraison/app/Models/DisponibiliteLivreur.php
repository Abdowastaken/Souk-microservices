<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Disponibilité et dernière position d'un livreur
 * (livraison_db.livreurs_disponibilite). Jamais exposée au client.
 */
class DisponibiliteLivreur extends Model
{
    protected $table = 'livreurs_disponibilite';

    protected $primaryKey = 'livreur_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public const CREATED_AT = null;

    protected $fillable = [
        'livreur_id',
        'disponible',
        'marche_id',
        'ville_normalisee',
        'latitude',
        'longitude',
        'precision_m',
        'position_maj_le',
    ];

    protected $casts = [
        'livreur_id' => 'string',
        'marche_id' => 'string',
        'disponible' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
        'precision_m' => 'float',
        'position_maj_le' => 'datetime',
    ];

    public function positionRecente(): bool
    {
        return $this->latitude !== null
            && $this->position_maj_le !== null
            && $this->position_maj_le->gte(now()->subSeconds((int) config('livraison.position_peremption_s')));
    }
}
