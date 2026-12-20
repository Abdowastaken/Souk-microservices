<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Commande d'un client final chez UN marchand (commandes_db.commandes_client).
 * Distincte de `commandes` (circuit de gros marchand -> fournisseur).
 * client_nom / client_prenom / marche_id sont des copies : aucune FK croisée.
 */
class CommandeClient extends Model
{
    protected $table = 'commandes_client';

    /** Statuts terminaux : plus aucune transition possible. */
    public const STATUTS_TERMINES = ['refusee', 'livree', 'retiree', 'annulee'];

    protected $fillable = [
        'client_id',
        'client_nom',
        'client_prenom',
        'marchand_id',
        'marche_id',
        'mode_reception',
        'telephone_contact',
        'adresse_livraison',
        'ville',
        'destination_latitude',
        'destination_longitude',
        'note',
        'date_souhaitee',
        'statut',
        'livraison_etape',
        'statut_paiement',
        'frais_livraison',
        'montant_total',
        'motif',
        'decision_stock',
        'decision_stock_le',
    ];

    protected $casts = [
        'id' => 'string',
        'client_id' => 'string',
        'marchand_id' => 'string',
        'marche_id' => 'string',
        'date_souhaitee' => 'date:Y-m-d',
        'destination_latitude' => 'decimal:6',
        'destination_longitude' => 'decimal:6',
        'frais_livraison' => 'decimal:2',
        'montant_total' => 'decimal:2',
        'decision_stock_le' => 'datetime',
    ];

    public function lignes(): HasMany
    {
        return $this->hasMany(LigneCommandeClient::class, 'commande_client_id')->orderBy('id');
    }

    public function historique(): HasMany
    {
        return $this->hasMany(HistoriqueCommandeClient::class, 'commande_client_id')->orderBy('created_at')->orderBy('id');
    }

    public function estTerminee(): bool
    {
        return in_array($this->statut, self::STATUTS_TERMINES, true);
    }

    public function sousTotal(): string
    {
        return bcsub((string) $this->montant_total, (string) $this->frais_livraison, 2);
    }
}
