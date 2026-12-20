<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Models\LignePanier;
use App\Models\Panier;
use App\Support\Montant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Panier d'un client, sur le stock d'UN marchand (SOUK-36).
 *
 * Repris de b70cf22 (verrouillage de la ligne, transaction unique, prix relus
 * à l'affichage) et adapté :
 *  - une ligne = un stock de marchand (stock-ventes), pas une offre de gros ;
 *  - un panier ne contient qu'un marchand : ajouter le stock d'un autre
 *    marchand renvoie 409 panier_autre_marchand ;
 *  - les prix ne sont jamais stockés : ils sont relus dans stock-ventes à
 *    chaque lecture et figés dans la commande seulement à la validation.
 */
class ServicePanier
{
    public function __construct(private readonly ClientStock $stock) {}

    /**
     * @return array<string, mixed>
     */
    public function contenu(string $clientId): array
    {
        $panier = Panier::query()->where('client_id', $clientId)->first();

        return $this->enrichir($panier);
    }

    /**
     * @return array<string, mixed>
     */
    public function ajouter(string $clientId, string $stockId, string $quantiteKg): array
    {
        $quantite = Montant::quantite($quantiteKg);

        return DB::transaction(function () use ($clientId, $stockId, $quantite) {
            $panier = Panier::query()->firstOrCreate(['client_id' => $clientId]);
            $panier = Panier::query()->lockForUpdate()->findOrFail($panier->id);

            $stock = $this->stockOuErreur($stockId);
            $nombreLignes = $panier->lignes()->count();

            if ($nombreLignes > 0 && $panier->marchand_id !== null && $panier->marchand_id !== (string) $stock['marchand_id']) {
                throw new ConflitMetier(
                    'Votre panier contient déjà les produits d’un autre marchand. Videz-le ou validez-le avant d’ajouter ce produit.',
                    'panier_autre_marchand',
                    409,
                    ['marchand_panier_id' => $panier->marchand_id, 'marchand_produit_id' => (string) $stock['marchand_id']],
                );
            }

            $ligne = LignePanier::query()
                ->where('panier_id', $panier->id)
                ->where('stock_id', $stockId)
                ->lockForUpdate()
                ->first();

            $nouvelle = $ligne !== null ? bcadd((string) $ligne->quantite_kg, $quantite, 3) : $quantite;
            $this->exigerDisponible($stock, $nouvelle);

            if ($ligne !== null) {
                $ligne->update(['quantite_kg' => $nouvelle]);
            } else {
                $panier->lignes()->create(['stock_id' => $stockId, 'quantite_kg' => $nouvelle]);
            }

            $panier->update(['marchand_id' => (string) $stock['marchand_id']]);

            return $this->enrichir($panier->fresh());
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function modifier(string $clientId, string $stockId, string $quantiteKg): array
    {
        $quantite = Montant::quantite($quantiteKg);

        return DB::transaction(function () use ($clientId, $stockId, $quantite) {
            $panier = Panier::query()->where('client_id', $clientId)->lockForUpdate()->first();
            $ligne = $panier?->lignes()->where('stock_id', $stockId)->first();

            if ($ligne === null) {
                throw new ConflitMetier('Ce produit n’est pas dans votre panier.', 'ligne_panier_introuvable', 404);
            }

            $this->exigerDisponible($this->stockOuErreur($stockId), $quantite);

            $ligne->update(['quantite_kg' => $quantite]);

            return $this->enrichir($panier->fresh());
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function retirer(string $clientId, string $stockId): array
    {
        return DB::transaction(function () use ($clientId, $stockId) {
            $panier = Panier::query()->where('client_id', $clientId)->lockForUpdate()->first();

            if ($panier === null) {
                return $this->enrichir(null);
            }

            $panier->lignes()->where('stock_id', $stockId)->delete();

            if ($panier->lignes()->count() === 0) {
                $panier->update(['marchand_id' => null]);
            }

            return $this->enrichir($panier->fresh());
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function vider(string $clientId): array
    {
        $panier = Panier::query()->where('client_id', $clientId)->first();

        if ($panier !== null) {
            DB::transaction(function () use ($panier) {
                $panier->lignes()->delete();
                $panier->update(['marchand_id' => null]);
            });
        }

        return $this->enrichir(null);
    }

    /**
     * Lignes du panier et stocks relus (utilisé par la validation).
     *
     * @return array{panier: Panier|null, lignes: Collection<int, LignePanier>, stocks: array<string, array<string, mixed>>}
     */
    public function pourValidation(string $clientId): array
    {
        $panier = Panier::query()->where('client_id', $clientId)->first();
        $lignes = $panier?->lignes()->get() ?? collect();

        return [
            'panier' => $panier,
            'lignes' => $lignes,
            'stocks' => $this->stock->stocksLot($lignes->pluck('stock_id')->map(fn ($id) => (string) $id)->all()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stockOuErreur(string $stockId): array
    {
        $stock = $this->stock->stocksLot([$stockId])[$stockId] ?? null;

        if ($stock === null) {
            throw new ConflitMetier('Produit introuvable chez ce marchand.', 'stock_introuvable', 422);
        }

        return $stock;
    }

    /**
     * @param  array<string, mixed>  $stock
     */
    private function exigerDisponible(array $stock, string $quantite): void
    {
        $disponible = Montant::quantite((string) $stock['quantite_kg']);

        if (bccomp($quantite, $disponible, 3) > 0) {
            throw new ConflitMetier(
                'Quantité demandée supérieure au stock disponible pour « '.$stock['produit_nom'].' » ('.$disponible.' kg).',
                'stock_insuffisant',
                409,
                [[
                    'stock_id' => (string) $stock['id'],
                    'produit_nom' => (string) $stock['produit_nom'],
                    'demande_kg' => $quantite,
                    'disponible_kg' => $disponible,
                ]],
            );
        }
    }

    /**
     * Lecture enrichie : prix et noms relus dans stock-ventes ; problèmes
     * signalés ligne par ligne (produit retiré, stock insuffisant) sans
     * jamais bloquer l'affichage du panier.
     *
     * @return array<string, mixed>
     */
    private function enrichir(?Panier $panier): array
    {
        $fraisLivraison = Montant::arrondir((string) config('souk.frais_livraison_dh'));
        $lignesPanier = $panier?->lignes()->get() ?? collect();

        if ($lignesPanier->isEmpty()) {
            return [
                'marchand_id' => null,
                'marche_id' => null,
                'lignes' => [],
                'nombre_articles' => 0,
                'problemes' => 0,
                'sous_total' => '0.00',
                'frais_livraison' => $fraisLivraison,
            ];
        }

        $stocks = $this->stock->stocksLot($lignesPanier->pluck('stock_id')->map(fn ($id) => (string) $id)->all());
        $lignes = [];
        $sousTotal = '0.00';
        $problemes = 0;
        $marcheId = null;

        foreach ($lignesPanier as $ligne) {
            $stockId = (string) $ligne->stock_id;
            $stock = $stocks[$stockId] ?? null;
            $quantite = Montant::quantite((string) $ligne->quantite_kg);
            $probleme = null;

            if ($stock === null || bccomp(Montant::quantite((string) $stock['quantite_kg']), '0', 3) <= 0) {
                $probleme = 'Ce produit n’est plus disponible.';
            } elseif ((string) $stock['marchand_id'] !== (string) $panier->marchand_id) {
                $probleme = 'Ce produit n’appartient plus au marchand du panier.';
            } elseif (bccomp($quantite, Montant::quantite((string) $stock['quantite_kg']), 3) > 0) {
                $probleme = 'Stock insuffisant (disponible : '.$stock['quantite_kg'].' kg).';
            }

            $prix = $stock !== null ? (string) $stock['prix_vente_kg'] : null;
            $ligneTotal = $prix !== null ? Montant::arrondir(bcmul($quantite, $prix, 3)) : '0.00';

            if ($probleme === null) {
                $sousTotal = bcadd($sousTotal, $ligneTotal, 2);
            } else {
                $problemes++;
            }

            $marcheId ??= $stock['marche_id'] ?? null;

            $lignes[] = [
                'stock_id' => $stockId,
                'produit_id' => $stock !== null ? (string) $stock['produit_id'] : null,
                'produit_nom' => $stock['produit_nom'] ?? null,
                'quantite_kg' => $quantite,
                'quantite_disponible_kg' => $stock['quantite_kg'] ?? null,
                'prix_kg' => $prix,
                'sous_total' => $ligneTotal,
                'valide' => $probleme === null,
                'probleme' => $probleme,
            ];
        }

        return [
            'marchand_id' => $panier->marchand_id,
            'marche_id' => $marcheId !== null ? (string) $marcheId : null,
            'lignes' => $lignes,
            'nombre_articles' => count($lignes),
            'problemes' => $problemes,
            'sous_total' => $sousTotal,
            'frais_livraison' => $fraisLivraison,
        ];
    }
}
