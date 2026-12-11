<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'une commande (commandes_db.lignes_commande).
 * produit_nom et prix_kg sont copiés depuis catalogue au moment de l'achat.
 */
class LigneCommande extends Model
{
    protected $table = 'lignes_commande';

    public $timestamps = false;

    protected $fillable = [
        'commande_id',
        'offre_id',
        'produit_id',
        'produit_nom',
        'quantite_kg',
        'prix_kg',
        'quantite_recue_kg',
    ];

    protected $casts = [
        'id' => 'string',
        'commande_id' => 'string',
        'offre_id' => 'string',
        'produit_id' => 'string',
        'quantite_kg' => 'decimal:3',
        'prix_kg' => 'decimal:2',
        'quantite_recue_kg' => 'decimal:3',
    ];

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class, 'commande_id');
    }

    public function montantLigne(): string
    {
        return bcmul((string) $this->quantite_kg, (string) $this->prix_kg, 2);
    }
}
