<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Profil d'analyse du client final (utilisateurs_db.clients).
 * Les données identifiantes restent dans utilisateurs ; le data analyst lit
 * la vue anonymisée v_clients_analyse.
 */
class Client extends Model
{
    use HasFactory;

    protected $table = 'clients';

    protected $fillable = [
        'utilisateur_id',
        'quartier',
        'profession',
        'taille_foyer',
        'mode_reception_prefere',
        'canal_decouverte',
        'consentement_donnees',
        'date_consentement',
    ];

    protected $casts = [
        'id' => 'string',
        'utilisateur_id' => 'string',
        'taille_foyer' => 'integer',
        'consentement_donnees' => 'boolean',
        'date_consentement' => 'datetime',
    ];

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id');
    }
}
