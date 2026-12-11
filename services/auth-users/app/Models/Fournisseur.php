<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Profil fournisseur (utilisateurs_db.fournisseurs).
 * Un fournisseur n'est autorisé à publier des offres qu'une fois validé.
 */
class Fournisseur extends Model
{
    use HasFactory;

    protected $table = 'fournisseurs';

    protected $fillable = [
        'utilisateur_id',
        'type',
        'ville',
        'adresse',
        'superficie_ha',
        'cultures_principales',
        'statut_validation',
        'valide_par',
        'date_validation',
        'motif_refus',
    ];

    protected $casts = [
        'id' => 'string',
        'utilisateur_id' => 'string',
        'valide_par' => 'string',
        'superficie_ha' => 'decimal:2',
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
