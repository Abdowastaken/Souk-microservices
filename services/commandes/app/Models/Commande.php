<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Commande d'un marchand ou d'un client auprès d'un fournisseur unique
 * (commandes_db.commandes). Exactement un acheteur : marchand_id ou client_id.
 * marche_id est copié à la création : aucune FK croisée entre bases.
 */
class Commande extends Model
{
    protected $table = 'commandes';

    protected $fillable = [
        'marchand_id',
        'client_id',
        'fournisseur_id',
        'marche_id',
        'mode_livraison',
        'adresse_livraison',
        'telephone_contact',
        'date_souhaitee',
        'statut',
        'statut_paiement',
        'montant_total',
    ];

    protected $casts = [
        'id' => 'string',
        'marchand_id' => 'string',
        'client_id' => 'string',
        'fournisseur_id' => 'string',
        'marche_id' => 'string',
        'date_souhaitee' => 'date:Y-m-d',
        'montant_total' => 'decimal:2',
    ];

    public function lignes(): HasMany
    {
        return $this->hasMany(LigneCommande::class, 'commande_id');
    }

    public function livraison(): HasOne
    {
        return $this->hasOne(Livraison::class, 'commande_id');
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class, 'commande_id');
    }

    public function reclamations(): HasMany
    {
        return $this->hasMany(Reclamation::class, 'commande_id');
    }

    public function montantPaye(): string
    {
        $total = '0.00';

        foreach ($this->paiements as $paiement) {
            $total = bcadd($total, (string) $paiement->montant, 2);
        }

        return $total;
    }
}
