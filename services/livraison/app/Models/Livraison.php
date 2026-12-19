<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mission de livraison (livraison_db.livraisons).
 * Les identifiants inter-services sont des copies locales : aucune jointure
 * vers une autre base. lignes_json est un instantané des lignes de commande.
 */
class Livraison extends Model
{
    protected $table = 'livraisons';

    protected $fillable = [
        'commande_id',
        'client_id',
        'client_nom',
        'client_prenom',
        'marchand_id',
        'marche_id',
        'livreur_id',
        'mode_livraison',
        'adresse',
        'ville',
        'telephone_client',
        'date_souhaitee',
        'date_reelle',
        'montant_total',
        'lignes_json',
        'statut',
        'motif_echec',
    ];

    protected $casts = [
        'id' => 'string',
        'commande_id' => 'string',
        'client_id' => 'string',
        'marchand_id' => 'string',
        'marche_id' => 'string',
        'livreur_id' => 'string',
        'date_souhaitee' => 'date',
        'date_reelle' => 'date',
        'montant_total' => 'decimal:2',
        'lignes_json' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * @return HasMany<LivraisonHistorique, $this>
     */
    public function historique(): HasMany
    {
        return $this->hasMany(LivraisonHistorique::class, 'livraison_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }
}
