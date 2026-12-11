<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Demande de réinitialisation de mot de passe (clé primaire = telephone).
 * Le jeton est stocké haché, jamais en clair.
 */
class ReinitialisationMotDePasse extends Model
{
    protected $table = 'reinitialisations_mot_de_passe';

    protected $primaryKey = 'telephone';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'telephone',
        'token',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
