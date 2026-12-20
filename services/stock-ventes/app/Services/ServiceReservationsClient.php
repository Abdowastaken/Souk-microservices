<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Models\ReservationClient;
use App\Models\Stock;
use App\Models\Vente;
use App\Support\Montant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Réservations de stock pour les commandes client (appelé par commandes).
 *
 * - reserver : décrémentation ATOMIQUE ligne par ligne
 *   (UPDATE ... WHERE quantite_kg >= ?) dans une seule transaction : si une
 *   ligne manque, rien n'est écrit et le 409 détaille chaque ligne.
 *   Idempotent sur commande_client_id.
 * - liberer : remet en vente ce qui est encore réservé (idempotent).
 * - perte : la marchandise est déclarée perdue après un échec de livraison.
 *   Le stock a déjà été sorti à la réservation : le mouvement « perte » est
 *   une trace (quantite_kg = 0, quantité dans le motif) et quantite_kg du
 *   stock ne change pas. La quantité perdue reste lisible dans
 *   reservations_client (statut perdue).
 * - vendre : commande terminée, vente confirmée canal en_ligne, sans second
 *   mouvement de stock.
 */
class ServiceReservationsClient
{
    /**
     * @param  array<int, array{stock_id: int|string, quantite_kg: int|float|string}>  $lignes
     * @return Collection<int, ReservationClient>
     */
    public function reserver(string $commandeClientId, string $marchandId, array $lignes): Collection
    {
        $existantes = $this->reservations($commandeClientId);

        if ($existantes->isNotEmpty()) {
            return $this->rejeu($existantes, $marchandId);
        }

        $quantites = $this->regrouper($lignes);

        try {
            return DB::transaction(function () use ($commandeClientId, $marchandId, $quantites) {
                $stocks = Stock::query()
                    ->whereIn('id', array_keys($quantites))
                    ->get()
                    ->keyBy(fn (Stock $stock) => (string) $stock->id);

                foreach (array_keys($quantites) as $stockId) {
                    $stock = $stocks->get((string) $stockId);

                    if ($stock === null) {
                        throw new ConflitMetier('Stock introuvable : '.$stockId.'.', 'stock_introuvable', 422);
                    }

                    if ((string) $stock->marchand_id !== $marchandId) {
                        throw new ConflitMetier(
                            'Le stock '.$stockId.' n’appartient pas au marchand de la commande.',
                            'stock_autre_marchand',
                            422,
                        );
                    }
                }

                $manquants = [];

                foreach ($quantites as $stockId => $quantite) {
                    // Atomique : la ligne n'est décrémentée que si la quantité
                    // suffit au moment même de l'écriture.
                    $modifiees = DB::update(
                        'UPDATE stocks SET quantite_kg = quantite_kg - ? WHERE id = ? AND marchand_id = ? AND quantite_kg >= ?',
                        [$quantite, $stockId, $marchandId, $quantite],
                    );

                    if ($modifiees === 0) {
                        $manquants[] = [
                            'stock_id' => (string) $stockId,
                            'produit_nom' => (string) $stocks->get((string) $stockId)->produit_nom,
                            'demande_kg' => $quantite,
                            // Lecture verrouillante : la valeur validée, pas
                            // l'instantané REPEATABLE READ de la transaction.
                            'disponible_kg' => (string) Stock::query()->whereKey($stockId)->lockForUpdate()->value('quantite_kg'),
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
                        409,
                        $manquants,
                    );
                }

                foreach ($quantites as $stockId => $quantite) {
                    ReservationClient::create([
                        'commande_client_id' => $commandeClientId,
                        'marchand_id' => $marchandId,
                        'stock_id' => (string) $stockId,
                        'quantite_kg' => $quantite,
                        'statut' => 'reservee',
                    ]);

                    DB::table('mouvements_stock')->insert([
                        'stock_id' => $stockId,
                        'type' => 'reservation_client',
                        'quantite_kg' => bcsub('0', $quantite, 3),
                        'reference_type' => 'commande_client',
                        'reference_id' => $commandeClientId,
                        'motif' => 'Réservation commande client '.$commandeClientId,
                    ]);
                }

                return $this->reservations($commandeClientId);
            });
        } catch (QueryException $exception) {
            // Deux appels simultanés pour la même commande : le second bute
            // sur l'unicité (commande, stock). La transaction est annulée
            // (aucun double décrément) et l'on renvoie la réservation gagnante.
            if (str_starts_with((string) $exception->getCode(), '23')) {
                $gagnantes = $this->reservations($commandeClientId);

                if ($gagnantes->isNotEmpty()) {
                    return $this->rejeu($gagnantes, $marchandId);
                }
            }

            throw $exception;
        }
    }

    /**
     * @return array{commande_client_id: string, liberees: int, reservations: Collection<int, ReservationClient>}
     */
    public function liberer(string $commandeClientId): array
    {
        return DB::transaction(function () use ($commandeClientId) {
            $reservations = $this->verrouiller($commandeClientId);
            $this->exigerAucuneCloture($reservations, 'liberer');

            $liberees = 0;

            foreach ($reservations->where('statut', 'reservee') as $reservation) {
                $quantite = (string) $reservation->quantite_kg;

                DB::update('UPDATE stocks SET quantite_kg = quantite_kg + ? WHERE id = ?', [$quantite, $reservation->stock_id]);

                DB::table('mouvements_stock')->insert([
                    'stock_id' => $reservation->stock_id,
                    'type' => 'liberation_client',
                    'quantite_kg' => $quantite,
                    'reference_type' => 'commande_client',
                    'reference_id' => $commandeClientId,
                    'motif' => 'Remise en vente, commande client '.$commandeClientId,
                ]);

                $reservation->update(['statut' => 'liberee']);
                $liberees++;
            }

            return [
                'commande_client_id' => $commandeClientId,
                'liberees' => $liberees,
                'reservations' => $this->reservations($commandeClientId),
            ];
        });
    }

    /**
     * @return array{commande_client_id: string, perdues: int, reservations: Collection<int, ReservationClient>}
     */
    public function perte(string $commandeClientId): array
    {
        return DB::transaction(function () use ($commandeClientId) {
            $reservations = $this->verrouiller($commandeClientId);

            if ($reservations->isEmpty()) {
                throw new ConflitMetier(
                    'Aucune réservation pour la commande client '.$commandeClientId.'.',
                    'reservation_introuvable',
                    404,
                );
            }

            $this->exigerAucuneCloture($reservations, 'perte');

            $perdues = 0;

            foreach ($reservations->where('statut', 'reservee') as $reservation) {
                DB::table('mouvements_stock')->insert([
                    'stock_id' => $reservation->stock_id,
                    'type' => 'perte',
                    'quantite_kg' => '0.000',
                    'reference_type' => 'commande_client',
                    'reference_id' => $commandeClientId,
                    'motif' => 'Perte déclarée après échec de livraison : '.$reservation->quantite_kg
                        .' kg (commande client '.$commandeClientId.', déjà sortis du stock à la réservation)',
                ]);

                $reservation->update(['statut' => 'perdue']);
                $perdues++;
            }

            return [
                'commande_client_id' => $commandeClientId,
                'perdues' => $perdues,
                'reservations' => $this->reservations($commandeClientId),
            ];
        });
    }

    /**
     * Commande terminée (livrée ou retirée) : vente confirmée canal en_ligne.
     * Appelé dans la transaction du consommateur ; idempotent par
     * ventes.commande_client_id (UNIQUE).
     *
     * @param  array<int, array{stock_id: int|string, quantite_kg: int|float|string, prix_kg: int|float|string}>  $lignes
     */
    public function vendre(string $commandeClientId, string $marchandId, array $lignes): ?Vente
    {
        if (Vente::query()->where('commande_client_id', $commandeClientId)->exists()) {
            return null;
        }

        $total = '0.00';
        $aLignes = [];

        foreach ($lignes as $ligne) {
            $quantite = Montant::quantite((string) $ligne['quantite_kg']);
            $prix = Montant::arrondir((string) $ligne['prix_kg']);
            $total = bcadd($total, bcmul($quantite, $prix, 2), 2);
            $aLignes[] = ['stock_id' => (string) $ligne['stock_id'], 'quantite_kg' => $quantite, 'prix_kg' => $prix];
        }

        $vente = Vente::create([
            'marchand_id' => $marchandId,
            'total' => Montant::arrondir($total),
            'statut' => 'confirmee',
            'canal' => 'en_ligne',
            'commande_client_id' => $commandeClientId,
            'confirmee_le' => now(),
        ]);

        foreach ($aLignes as $ligne) {
            $vente->lignes()->create($ligne);
        }

        ReservationClient::query()
            ->where('commande_client_id', $commandeClientId)
            ->where('statut', 'reservee')
            ->update(['statut' => 'vendue']);

        return $vente;
    }

    /**
     * @return Collection<int, ReservationClient>
     */
    public function reservations(string $commandeClientId): Collection
    {
        return ReservationClient::query()
            ->with('stock')
            ->where('commande_client_id', $commandeClientId)
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, ReservationClient>
     */
    private function verrouiller(string $commandeClientId): Collection
    {
        return ReservationClient::query()
            ->with('stock')
            ->where('commande_client_id', $commandeClientId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Une réservation perdue ne peut plus être remise en vente, ni une
     * réservation remise en vente être déclarée perdue : la décision du
     * marchand est définitive. Une réservation vendue est close.
     *
     * @param  Collection<int, ReservationClient>  $reservations
     */
    private function exigerAucuneCloture(Collection $reservations, string $operation): void
    {
        $interdits = $operation === 'liberer' ? ['perdue', 'vendue'] : ['liberee', 'vendue'];

        if ($reservations->whereIn('statut', $interdits)->isNotEmpty()) {
            throw new ConflitMetier(
                'Cette réservation est déjà close ('.implode(', ', $reservations->pluck('statut')->unique()->all()).').',
                'reservation_cloturee',
                409,
            );
        }
    }

    /**
     * @param  Collection<int, ReservationClient>  $existantes
     * @return Collection<int, ReservationClient>
     */
    private function rejeu(Collection $existantes, string $marchandId): Collection
    {
        if ((string) $existantes->first()->marchand_id !== $marchandId) {
            throw new ConflitMetier(
                'Cette commande client est déjà réservée pour un autre marchand.',
                'reservation_conflit',
                409,
            );
        }

        return $existantes;
    }

    /**
     * Additionne les lignes portant sur le même stock et trie par id (ordre
     * stable des verrous de ligne, pas d'interblocage entre deux commandes).
     *
     * @param  array<int, array{stock_id: int|string, quantite_kg: int|float|string}>  $lignes
     * @return array<string, string>
     */
    private function regrouper(array $lignes): array
    {
        $quantites = [];

        foreach ($lignes as $ligne) {
            $id = (string) $ligne['stock_id'];
            $quantite = Montant::quantite((string) $ligne['quantite_kg']);

            if (bccomp($quantite, '0', 3) <= 0) {
                throw new ConflitMetier('La quantité réservée doit être strictement positive.', 'quantite_invalide', 422);
            }

            $quantites[$id] = bcadd($quantites[$id] ?? '0', $quantite, 3);
        }

        ksort($quantites, SORT_NUMERIC);

        return $quantites;
    }
}
