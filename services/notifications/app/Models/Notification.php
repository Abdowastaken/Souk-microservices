<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Notification persistante (notifications_db.notifications).
 *
 * Écrite par le consommateur RabbitMQ AVANT toute diffusion temps réel : la
 * liste REST reste la source de vérité quand le WebSocket est coupé.
 */
class Notification extends Model
{
    protected $table = 'notifications';

    public const UPDATED_AT = null;

    protected $fillable = [
        'destinataire_id',
        'destinataire_role',
        'type',
        'titre',
        'corps',
        'donnees',
        'evenement_id',
        'lue_le',
    ];

    protected function casts(): array
    {
        return [
            'donnees' => 'array',
            'lue_le' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<Notification>  $requete
     */
    public function scopeDe(Builder $requete, string $destinataireId): void
    {
        $requete->where('destinataire_id', $destinataireId);
    }

    /** Nom du canal privé Reverb, sans le préfixe « private- ». */
    public function canal(): string
    {
        return config('souk.canaux.'.$this->destinataire_role).'.'.$this->destinataire_id;
    }
}
