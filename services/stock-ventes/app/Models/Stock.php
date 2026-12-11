<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stock d'un produit pour un marchand (stock_ventes_db.stocks).
 * produit_nom est une copie locale : aucune jointure vers catalogue_db.
 */
class Stock extends Model
{
    protected $table = 'stocks';

    public $timestamps = false;

    protected $fillable = [
        'marchand_id',
        'produit_id',
        'produit_nom',
        'quantite_kg',
        'prix_vente_kg',
        'seuil_alerte_kg',
    ];

    protected $casts = [
        'id' => 'string',
        'marchand_id' => 'string',
        'produit_id' => 'string',
        'quantite_kg' => 'decimal:3',
        'prix_vente_kg' => 'decimal:2',
        'seuil_alerte_kg' => 'decimal:3',
        'updated_at' => 'datetime',
    ];

    public function lignesVente(): HasMany
    {
        return $this->hasMany(LigneVente::class, 'stock_id');
    }

    public function mouvements(): HasMany
    {
        return $this->hasMany(MouvementStock::class, 'stock_id');
    }

    public function sousSeuil(): bool
    {
        return bccomp((string) $this->quantite_kg, (string) $this->seuil_alerte_kg, 3) <= 0;
    }
}
