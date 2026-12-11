<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Models\LigneVente;
use App\Models\Stock;
use App\Models\Vente;
use App\Support\Metriques;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;

/**
 * Ventes de détail (point de vente).
 *
 * Un brouillon ne touche jamais au stock. La confirmation verrouille les
 * lignes de stock (SELECT ... FOR UPDATE), vérifie l'ensemble des quantités
 * puis décrémente et historise. En cas de stock insuffisant, rien n'est écrit :
 * la vente reste un brouillon.
 */
class ServiceVentes
{
    /**
     * @param  array<int, array{stock_id: int|string, quantite_kg: string|int|float}>  $lignes
     */
    public function creerBrouillon(string $marchandId, array $lignes): Vente
    {
        $ids = array_map(fn (array $ligne) => (string) $ligne['stock_id'], $lignes);

        $stocks = Stock::query()
            ->where('marchand_id', $marchandId)
            ->whereIn('id', $ids)
            ->get()
            ->keyBy(fn (Stock $stock) => (string) $stock->id);

        foreach ($ids as $id) {
            if (! $stocks->has($id)) {
                throw new ConflitMetier('Stock introuvable : '.$id.'.', 'stock_introuvable', 422);
            }
        }

        $total = '0.00';
        $aLignes = [];

        foreach ($lignes as $ligne) {
            /** @var Stock $stock */
            $stock = $stocks->get((string) $ligne['stock_id']);
            $quantite = Montant::quantite((string) $ligne['quantite_kg']);

            if (bccomp($quantite, '0', 3) <= 0) {
                throw new ConflitMetier('La quantité vendue doit être strictement positive.', 'quantite_invalide', 422);
            }

            $prix = (string) $stock->prix_vente_kg;
            $total = bcadd($total, bcmul($quantite, $prix, 2), 2);

            $aLignes[] = [
                'stock_id' => (string) $stock->id,
                'quantite_kg' => $quantite,
                'prix_kg' => $prix,
            ];
        }

        return DB::transaction(function () use ($marchandId, $aLignes, $total) {
            $vente = Vente::create([
                'marchand_id' => $marchandId,
                'total' => Montant::arrondir($total),
                'statut' => 'brouillon',
            ]);

            foreach ($aLignes as $ligne) {
                $vente->lignes()->create($ligne);
            }

            return $vente->load('lignes.stock');
        });
    }

    public function confirmer(Vente $vente): Vente
    {
        if ($vente->statut === 'confirmee') {
            return $vente->fresh('lignes.stock');
        }

        if ($vente->statut !== 'brouillon') {
            throw new ConflitMetier(
                'Seule une vente en brouillon peut être confirmée (statut : '.$vente->statut.').',
                'vente_non_modifiable',
                409,
            );
        }

        $venteConfirmee = DB::transaction(function () use ($vente) {
            /** @var Vente $verrou */
            $verrou = Vente::query()->lockForUpdate()->findOrFail($vente->id);

            if ($verrou->statut === 'confirmee') {
                return $verrou->fresh('lignes.stock');
            }

            if ($verrou->statut !== 'brouillon') {
                throw new ConflitMetier('Cette vente a été annulée.', 'vente_non_modifiable', 409);
            }

            $lignes = $verrou->lignes()->orderBy('id')->get();

            if ($lignes->isEmpty()) {
                throw new ConflitMetier('La vente ne contient aucune ligne.', 'vente_vide', 422);
            }

            $stocks = Stock::query()
                ->where('marchand_id', $verrou->marchand_id)
                ->whereIn('id', $lignes->pluck('stock_id')->unique()->values())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (Stock $stock) => (string) $stock->id);

            $manquants = [];

            foreach ($lignes as $ligne) {
                /** @var LigneVente $ligne */
                $stock = $stocks->get((string) $ligne->stock_id);

                if (! $stock) {
                    throw new ConflitMetier('Stock introuvable : '.$ligne->stock_id.'.', 'stock_introuvable', 422);
                }

                $disponible = (string) $stock->quantite_kg;

                if (bccomp($disponible, (string) $ligne->quantite_kg, 3) < 0) {
                    $manquants[] = [
                        'stock_id' => (string) $stock->id,
                        'produit_nom' => (string) $stock->produit_nom,
                        'demande_kg' => (string) $ligne->quantite_kg,
                        'disponible_kg' => $disponible,
                    ];
                }
            }

            if ($manquants !== []) {
                throw new ConflitMetier(
                    'Stock insuffisant : '.implode(', ', array_map(
                        fn (array $m) => $m['produit_nom'].' (demandé '.$m['demande_kg'].' kg, disponible '.$m['disponible_kg'].' kg)',
                        $manquants,
                    )).'.',
                    'stock_insuffisant',
                    422,
                );
            }

            foreach ($lignes as $ligne) {
                /** @var LigneVente $ligne */
                /** @var Stock $stock */
                $stock = $stocks->get((string) $ligne->stock_id);
                $nouvelleQuantite = bcsub((string) $stock->quantite_kg, (string) $ligne->quantite_kg, 3);

                $stock->update(['quantite_kg' => $nouvelleQuantite]);

                $stock->mouvements()->create([
                    'type' => 'vente',
                    'quantite_kg' => bcsub('0', (string) $ligne->quantite_kg, 3),
                    'reference_type' => 'vente',
                    'reference_id' => (string) $verrou->id,
                    'motif' => null,
                ]);
            }

            $verrou->update([
                'statut' => 'confirmee',
                'confirmee_le' => now(),
            ]);

            return $verrou->fresh('lignes.stock');
        });

        Metriques::incrementer('pos_sales_confirmed_total');

        return $venteConfirmee;
    }

    public function annuler(Vente $vente): Vente
    {
        if ($vente->statut === 'annulee') {
            return $vente->fresh('lignes.stock');
        }

        return DB::transaction(function () use ($vente) {
            /** @var Vente $verrou */
            $verrou = Vente::query()->lockForUpdate()->findOrFail($vente->id);

            if ($verrou->statut === 'annulee') {
                return $verrou->fresh('lignes.stock');
            }

            if ($verrou->statut === 'brouillon') {
                $verrou->update(['statut' => 'annulee']);

                return $verrou->fresh('lignes.stock');
            }

            $lignes = $verrou->lignes()->orderBy('id')->get();

            $stocks = Stock::query()
                ->where('marchand_id', $verrou->marchand_id)
                ->whereIn('id', $lignes->pluck('stock_id')->unique()->values())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (Stock $stock) => (string) $stock->id);

            foreach ($lignes as $ligne) {
                /** @var LigneVente $ligne */
                $stock = $stocks->get((string) $ligne->stock_id);

                if (! $stock) {
                    throw new ConflitMetier('Stock introuvable : '.$ligne->stock_id.'.', 'stock_introuvable', 422);
                }

                $stock->update([
                    'quantite_kg' => bcadd((string) $stock->quantite_kg, (string) $ligne->quantite_kg, 3),
                ]);

                $stock->mouvements()->create([
                    'type' => 'annulation_vente',
                    'quantite_kg' => (string) $ligne->quantite_kg,
                    'reference_type' => 'vente',
                    'reference_id' => (string) $verrou->id,
                    'motif' => 'Annulation de la vente '.$verrou->id,
                ]);
            }

            $verrou->update(['statut' => 'annulee']);

            return $verrou->fresh('lignes.stock');
        });
    }
}
