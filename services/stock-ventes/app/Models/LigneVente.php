<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'une vente de détail (stock_ventes_db.lignes_vente).
 * prix_kg est copié depuis le stock au moment de la vente.
 */
class LigneVente extends Model
{
    protected $table = 'lignes_vente';

    public $timestamps = false;

    protected $fillable = [
        'vente_id',
        'stock_id',
        'quantite_kg',
        'prix_kg',
    ];

    protected $casts = [
        'id' => 'string',
        'vente_id' => 'string',
        'stock_id' => 'string',
        'quantite_kg' => 'decimal:3',
        'prix_kg' => 'decimal:2',
    ];

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class, 'vente_id');
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class, 'stock_id');
    }

    public function montantLigne(): string
    {
        return bcmul((string) $this->quantite_kg, (string) $this->prix_kg, 2);
    }
}
