<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Models\LignePanier;
use App\Models\Panier;
use App\Support\Montant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Panier d'un client, sur le stock des marchands d'UN marché (SOUK-36).
 *
 * Repris de b70cf22 (verrouillage de la ligne, transaction unique, prix relus
 * à l'affichage) et adapté :
 *  - une ligne = un stock de marchand (stock-ventes), pas une offre de gros ;
 *  - un panier peut mélanger plusieurs marchands du MÊME marché ; ajouter le
 *    stock d'un autre marché renvoie 409 panier_autre_marche. Le marché du
 *    panier se déduit des stocks de ses lignes (relus dans stock-ventes) :
 *    rien n'est stocké. Un stock sans marché renseigné ne se mélange qu'avec
 *    les stocks de son propre marchand (ancienne règle) ;
 *  - à la validation, le panier devient une commande par marchand
 *    (ServiceCommandesClient::valider) ; paniers.marchand_id n'est plus
 *    utilisé et reste NULL ;
 *  - les prix ne sont jamais stockés : ils sont relus dans stock-ventes à
 *    chaque lecture et figés dans la commande seulement à la validation.
 */
class ServicePanier
{
    public function __construct(
        private readonly ClientStock $stock,
        private readonly ClientAuthUsers $authUsers,
        private readonly ClientMarche $marches,
    ) {}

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

            // Un seul appel : le stock ajouté et ceux déjà dans le panier.
            $idsPanier = $panier->lignes()->pluck('stock_id')->map(fn ($id) => (string) $id)->all();
            $stocks = $this->stock->stocksLot(array_values(array_unique([...$idsPanier, $stockId])));
            $stock = $stocks[$stockId] ?? null;

            if ($stock === null) {
                throw new ConflitMetier('Produit introuvable chez ce marchand.', 'stock_introuvable', 422);
            }

            $marchePanier = self::marcheDuPanier($idsPanier, $stocks);

            if ($marchePanier !== null && $marchePanier !== self::cleMarche($stock)) {
                throw new ConflitMetier(
                    'Votre panier contient déjà les produits d’un autre marché. Videz-le ou validez-le avant d’ajouter ce produit.',
                    'panier_autre_marche',
                    409,
                    [
                        'marche_panier_id' => self::marcheAffiche($marchePanier),
                        'marche_produit_id' => self::marcheAffiche(self::cleMarche($stock)),
                    ],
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
     * Clé de regroupement d'un stock : son marché, ou à défaut son marchand
     * (stock ancien sans marché renseigné, voir stocks:rattacher-marches).
     *
     * @param  array<string, mixed>  $stock
     */
    public static function cleMarche(array $stock): string
    {
        $marcheId = $stock['marche_id'] ?? null;

        return $marcheId !== null && (string) $marcheId !== ''
            ? 'marche:'.$marcheId
            : 'marchand:'.$stock['marchand_id'];
    }

    /**
     * Marché du panier, déduit de la première ligne dont le stock existe
     * encore (les lignes retirées de la vente ne fixent rien).
     *
     * @param  array<int, string>  $idsPanier
     * @param  array<string, array<string, mixed>>  $stocks
     */
    private static function marcheDuPanier(array $idsPanier, array $stocks): ?string
    {
        foreach ($idsPanier as $id) {
            if (isset($stocks[$id])) {
                return self::cleMarche($stocks[$id]);
            }
        }

        return null;
    }

    private static function marcheAffiche(string $cle): ?string
    {
        return str_starts_with($cle, 'marche:') ? substr($cle, 7) : null;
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
                'marchand_nom' => null,
                'marche_id' => null,
                'marche_nom' => null,
                'marchands' => [],
                'nombre_marchands' => 0,
                'lignes' => [],
                'nombre_articles' => 0,
                'problemes' => 0,
                'sous_total' => '0.00',
                'frais_livraison_par_commande' => $fraisLivraison,
                'frais_livraison' => '0.00',
            ];
        }

        $ids = $lignesPanier->pluck('stock_id')->map(fn ($id) => (string) $id)->all();
        $stocks = $this->stock->stocksLot($ids);
        $marchePanier = self::marcheDuPanier($ids, $stocks);
        $lignes = [];
        $sousTotal = '0.00';
        $problemes = 0;
        $marcheId = null;
        /** @var array<string, array{marchand_id: string, nombre_articles: int, sous_total: string}> $marchands */
        $marchands = [];
        /** @var array<string, string|null> $nomsMarchands */
        $nomsMarchands = [];
        $nomMarchand = function (?string $id) use (&$nomsMarchands): ?string {
            if ($id === null || $id === '') {
                return null;
            }

            return $nomsMarchands[$id] ??= $this->authUsers->nomMarchand($id);
        };

        foreach ($lignesPanier as $ligne) {
            $stockId = (string) $ligne->stock_id;
            $stock = $stocks[$stockId] ?? null;
            $quantite = Montant::quantite((string) $ligne->quantite_kg);
            $probleme = null;

            if ($stock === null || bccomp(Montant::quantite((string) $stock['quantite_kg']), '0', 3) <= 0) {
                $probleme = 'Ce produit n’est plus disponible.';
            } elseif (self::cleMarche($stock) !== $marchePanier) {
                $probleme = 'Ce produit n’est plus vendu dans le marché du panier.';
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
            $marchandId = $stock !== null ? (string) $stock['marchand_id'] : null;

            if ($marchandId !== null) {
                $marchands[$marchandId] ??= ['marchand_id' => $marchandId, 'nombre_articles' => 0, 'sous_total' => '0.00'];
                $marchands[$marchandId]['nombre_articles']++;

                if ($probleme === null) {
                    $marchands[$marchandId]['sous_total'] = bcadd($marchands[$marchandId]['sous_total'], $ligneTotal, 2);
                }
            }

            $lignes[] = [
                'stock_id' => $stockId,
                'marchand_id' => $marchandId,
                'marchand_nom' => $nomMarchand($marchandId),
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

        // Une commande, donc une course, par marchand : les frais de
        // livraison du panier sont ceux d'une commande multipliés par le
        // nombre de marchands.
        $nombreMarchands = count($marchands);
        $marcheNom = $marcheId !== null ? $this->marches->nomMarche((string) $marcheId) : null;
        $marchandUnique = $nombreMarchands === 1 ? (string) array_key_first($marchands) : null;

        return [
            // marchand_id : le marchand unique du panier, null s'il y en a plusieurs.
            'marchand_id' => $marchandUnique,
            'marchand_nom' => $nomMarchand($marchandUnique),
            'marche_id' => $marcheId !== null ? (string) $marcheId : null,
            'marche_nom' => $marcheNom,
            'marchands' => array_values(array_map(fn (array $m) => [
                ...$m,
                'marchand_nom' => $nomMarchand((string) $m['marchand_id']),
                'frais_livraison' => $fraisLivraison,
            ], $marchands)),
            'nombre_marchands' => $nombreMarchands,
            'lignes' => $lignes,
            'nombre_articles' => count($lignes),
            'problemes' => $problemes,
            'sous_total' => $sousTotal,
            'frais_livraison_par_commande' => $fraisLivraison,
            'frais_livraison' => Montant::arrondir(bcmul($fraisLivraison, (string) max(1, $nombreMarchands), 2)),
        ];
    }
}
