<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Models\MouvementStock;
use App\Models\Stock;
use App\Support\Montant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gestion du stock marchand : paramètres, pertes, ajustements et alertes.
 * Toute écriture de quantité passe par un mouvement historisé.
 */
class ServiceStocks
{
    /**
     * @param  array{prix_vente_kg?: string|int|float, seuil_alerte_kg?: string|int|float, marche_id?: string|null}  $donnees
     */
    public function mettreAJour(Stock $stock, array $donnees): Stock
    {
        if (($donnees['marche_id'] ?? null) !== null) {
            $stock->marche_id = (string) $donnees['marche_id'];
        }

        if (array_key_exists('prix_vente_kg', $donnees)) {
            $stock->prix_vente_kg = Montant::arrondir((string) $donnees['prix_vente_kg']);
        }

        if (array_key_exists('seuil_alerte_kg', $donnees)) {
            $stock->seuil_alerte_kg = Montant::quantite((string) $donnees['seuil_alerte_kg']);
        }

        $stock->save();

        return $stock->fresh();
    }

    /**
     * @param  array{type: string, quantite_kg: string|int|float, motif?: string|null}  $donnees
     * @return array{stock: Stock, mouvement: MouvementStock}
     */
    public function mouvement(Stock $stock, array $donnees): array
    {
        $type = $donnees['type'];
        $quantite = Montant::quantite((string) $donnees['quantite_kg']);

        if (bccomp($quantite, '0', 3) === 0) {
            throw new ConflitMetier('La quantité du mouvement ne peut pas être nulle.', 'quantite_nulle', 422);
        }

        $delta = match ($type) {
            'perte' => bccomp($quantite, '0', 3) > 0
                ? bcsub('0', $quantite, 3)
                : throw new ConflitMetier('Une perte doit être exprimée en quantité positive.', 'quantite_invalide', 422),
            'ajustement' => $quantite,
            default => throw new ConflitMetier('Type de mouvement non supporté.', 'type_mouvement_invalide', 422),
        };

        return DB::transaction(function () use ($stock, $type, $delta, $donnees) {
            /** @var Stock $verrou */
            $verrou = Stock::query()->lockForUpdate()->findOrFail($stock->id);

            $nouvelleQuantite = bcadd((string) $verrou->quantite_kg, $delta, 3);

            if (bccomp($nouvelleQuantite, '0', 3) < 0) {
                throw new ConflitMetier(
                    'Stock insuffisant : '.$verrou->quantite_kg.' kg disponibles, sortie de '.ltrim($delta, '-').' kg demandée.',
                    'stock_insuffisant',
                    422,
                );
            }

            $verrou->update(['quantite_kg' => $nouvelleQuantite]);

            $mouvement = $verrou->mouvements()->create([
                'type' => $type,
                'quantite_kg' => $delta,
                'reference_type' => null,
                'reference_id' => null,
                'motif' => $donnees['motif'] ?? null,
            ]);

            return ['stock' => $verrou->fresh(), 'mouvement' => $mouvement];
        });
    }

    /**
     * @return Collection<int, Stock>
     */
    public function stocksSousSeuil(string $marchandId): Collection
    {
        return Stock::query()
            ->where('marchand_id', $marchandId)
            ->whereColumn('quantite_kg', '<=', 'seuil_alerte_kg')
            ->orderBy('produit_nom')
            ->get();
    }
}
