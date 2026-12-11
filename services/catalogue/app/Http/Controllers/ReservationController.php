<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReservationRequest;
use App\Http\Resources\OffreResource;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Services\ServiceReservations;
use Illuminate\Http\JsonResponse;

/**
 * Réservation de stock pour commandes (routes internes protégées par
 * SERVICE_TOKEN). Le stock est décrémenté atomiquement ; la libération
 * restitue les quantités lors d'un refus ou d'une annulation.
 */
class ReservationController extends Controller
{
    public function __construct(private readonly ServiceReservations $service) {}

    public function store(ReservationRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $resultat = $this->service->reserver(
            (string) $donnees['commande_id'],
            (string) $donnees['offre_id'],
            (string) $donnees['quantite_kg'],
            isset($donnees['marche_id']) ? (string) $donnees['marche_id'] : null,
        );

        return response()->json([
            'reservation' => new ReservationResource($resultat['reservation']),
            'offre' => new OffreResource($resultat['offre']),
            'deja_reservee' => $resultat['deja_reservee'],
        ], $resultat['deja_reservee'] ? 200 : 201);
    }

    public function liberer(string $commandeId): JsonResponse
    {
        $resultat = $this->service->liberer($commandeId);

        return response()->json([
            'commande_id' => $commandeId,
            'liberations' => $resultat['liberees'],
            'quantite_liberee_kg' => $resultat['quantite_liberee_kg'],
        ]);
    }

    public function index(string $commandeId): JsonResponse
    {
        $reservations = Reservation::query()
            ->where('commande_id', $commandeId)
            ->orderBy('id')
            ->get();

        return response()->json([
            'reservations' => ReservationResource::collection($reservations)->resolve(request()),
        ]);
    }
}
