<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Profil livreur (utilisateurs_db.livreurs).
 * Un livreur est rattaché au marché de son compte (utilisateurs.marche_id) et
 * n'est validé que par un admin ou par le responsable de ce marché.
 */
class Livreur extends Model
{
    use HasFactory;

    protected $table = 'livreurs';

    protected $fillable = [
        'utilisateur_id',
        'type_vehicule',
        'zone_livraison',
        'statut_validation',
        'valide_par',
        'date_validation',
        'motif_refus',
    ];

    protected $casts = [
        'id' => 'string',
        'utilisateur_id' => 'string',
        'valide_par' => 'string',
        'date_validation' => 'datetime',
    ];

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id');
    }

    public function validePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'valide_par');
    }
}
