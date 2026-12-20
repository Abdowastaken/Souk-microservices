<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Vente de détail (stock_ventes_db.ventes) : brouillon, confirmée ou annulée.
 * canal : « caisse » (point de vente) ou « en_ligne » (commande client
 * terminée, créée par l'événement commande.client.terminee).
 */
class Vente extends Model
{
    protected $table = 'ventes';

    public $timestamps = false;

    protected $fillable = [
        'marchand_id',
        'total',
        'statut',
        'canal',
        'commande_client_id',
        'confirmee_le',
    ];

    protected $casts = [
        'id' => 'string',
        'marchand_id' => 'string',
        'total' => 'decimal:2',
        'commande_client_id' => 'string',
        'confirmee_le' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function lignes(): HasMany
    {
        return $this->hasMany(LigneVente::class, 'vente_id');
    }
}
