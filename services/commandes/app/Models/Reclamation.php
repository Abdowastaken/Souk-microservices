<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Réclamation du marchand sur une réception (commandes_db.reclamations).
 * ecart_pct = ((poids_attendu - poids_recu) / poids_attendu) * 100.
 */
class Reclamation extends Model
{
    protected $table = 'reclamations';

    public const UPDATED_AT = null;

    protected $fillable = [
        'commande_id',
        'motif',
        'description',
        'poids_attendu_kg',
        'poids_recu_kg',
        'ecart_pct',
        'photo_url',
        'statut',
        'reponse_fournisseur',
        'traitee_par',
    ];

    protected $casts = [
        'id' => 'string',
        'commande_id' => 'string',
        'poids_attendu_kg' => 'decimal:3',
        'poids_recu_kg' => 'decimal:3',
        'ecart_pct' => 'decimal:2',
        'traitee_par' => 'string',
    ];

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class, 'commande_id');
    }

    public function strike(): HasOne
    {
        return $this->hasOne(Strike::class, 'reclamation_id');
    }
}
