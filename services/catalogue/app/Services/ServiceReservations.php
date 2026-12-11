<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Models\FournisseurBloque;
use App\Models\Offre;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;

/**
 * Réservation de stock inter-services.
 *
 * L'atomicité repose sur un verrou de ligne MySQL (SELECT ... FOR UPDATE) :
 * la quantité disponible ne peut pas être survendue, même en concurrence.
 */
class ServiceReservations
{
    /**
     * @return array{reservation: Reservation, offre: Offre, deja_reservee: bool}
     */
    public function reserver(string $commandeId, string $offreId, string $quantiteKg, ?string $marcheId): array
    {
        return DB::transaction(function () use ($commandeId, $offreId, $quantiteKg, $marcheId) {
            $offre = Offre::lockForUpdate()->find($offreId);

            if (! $offre) {
                throw new ConflitMetier('Offre introuvable.', 'offre_introuvable', 404);
            }

            if ($this->fournisseurBloque((string) $offre->fournisseur_id, $marcheId)) {
                throw new ConflitMetier(
                    'Ce fournisseur est bloqué pour ce marché.',
                    'fournisseur_bloque',
                    409,
                );
            }

            // Idempotence : rejouer la même réservation ne décrémente pas deux fois.
            $existante = Reservation::query()
                ->where('commande_id', $commandeId)
                ->where('offre_id', $offreId)
                ->first();

            if ($existante) {
                return ['reservation' => $existante, 'offre' => $offre, 'deja_reservee' => true];
            }

            if ($offre->statut !== 'active') {
                throw new ConflitMetier('Cette offre n’est pas disponible à la réservation.', 'offre_indisponible', 409);
            }

            $disponible = (string) $offre->quantite_disponible_kg;

            if (bccomp($disponible, $quantiteKg, 3) < 0) {
                throw new ConflitMetier(
                    'Stock insuffisant : '.$disponible.' kg disponibles.',
                    'stock_insuffisant',
                    409,
                );
            }

            $restant = bcsub($disponible, $quantiteKg, 3);
            $offre->quantite_disponible_kg = $restant;

            if (bccomp($restant, '0', 3) === 0) {
                $offre->statut = 'epuisee';
            }

            $offre->save();

            $reservation = Reservation::create([
                'offre_id' => (string) $offre->id,
                'commande_id' => $commandeId,
                'quantite_kg' => $quantiteKg,
                'statut' => 'reservee',
            ]);

            return ['reservation' => $reservation, 'offre' => $offre, 'deja_reservee' => false];
        });
    }

    /**
     * Libère toutes les réservations encore actives d'une commande
     * (refus, annulation) et restitue le stock.
     *
     * @return array{liberees: int, quantite_liberee_kg: string}
     */
    public function liberer(string $commandeId): array
    {
        return DB::transaction(function () use ($commandeId) {
            $reservations = Reservation::query()
                ->where('commande_id', $commandeId)
                ->where('statut', '!=', 'liberee')
                ->lockForUpdate()
                ->get();

            $quantite = '0.000';

            foreach ($reservations as $reservation) {
                $offre = Offre::lockForUpdate()->find($reservation->offre_id);

                if ($offre) {
                    $offre->quantite_disponible_kg = bcadd(
                        (string) $offre->quantite_disponible_kg,
                        (string) $reservation->quantite_kg,
                        3,
                    );

                    if ($offre->statut === 'epuisee' && bccomp((string) $offre->quantite_disponible_kg, '0', 3) > 0) {
                        $offre->statut = 'active';
                    }

                    $offre->save();
                }

                $reservation->update(['statut' => 'liberee']);
                $quantite = bcadd($quantite, (string) $reservation->quantite_kg, 3);
            }

            return ['liberees' => $reservations->count(), 'quantite_liberee_kg' => $quantite];
        });
    }

    public function fournisseurBloque(string $fournisseurId, ?string $marcheId): bool
    {
        return FournisseurBloque::query()
            ->where('fournisseur_id', $fournisseurId)
            ->where(function ($requete) use ($marcheId) {
                $requete->whereNull('marche_id');

                if ($marcheId !== null) {
                    $requete->orWhere('marche_id', $marcheId);
                }
            })
            ->exists();
    }

    /**
     * Identifiants des fournisseurs à exclure pour un marché : blocages globaux
     * (marche_id NULL) et blocages propres au marché.
     *
     * @return array<int, string>
     */
    public function fournisseursBloques(?string $marcheId): array
    {
        return FournisseurBloque::query()
            ->where(function ($requete) use ($marcheId) {
                $requete->whereNull('marche_id');

                if ($marcheId !== null) {
                    $requete->orWhere('marche_id', $marcheId);
                }
            })
            ->pluck('fournisseur_id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }
}
