<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReservationClientRequest;
use App\Http\Requests\StocksLotRequest;
use App\Http\Resources\ReservationClientResource;
use App\Models\Stock;
use App\Services\ServiceReservationsClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Appels de commandes (jeton de service) pour les commandes client :
 * lecture groupée des stocks, réservation, libération et perte.
 */
class InterneReservationClientController extends Controller
{
    public function __construct(private readonly ServiceReservationsClient $service) {}

    public function stocks(StocksLotRequest $request): JsonResponse
    {
        $stocks = Stock::query()
            ->whereIn('id', $request->validated('stock_ids'))
            ->orderBy('id')
            ->get();

        return response()->json([
            'stocks' => $stocks->map(fn (Stock $stock) => [
                'id' => (string) $stock->id,
                'marchand_id' => (string) $stock->marchand_id,
                'marche_id' => $stock->marche_id,
                'produit_id' => (string) $stock->produit_id,
                'produit_nom' => $stock->produit_nom,
                'prix_vente_kg' => $stock->prix_vente_kg,
                'quantite_kg' => $stock->quantite_kg,
            ])->values(),
        ]);
    }

    public function reserver(ReservationClientRequest $request): JsonResponse
    {
        $donnees = $request->validated();
        $commandeId = (string) $donnees['commande_client_id'];

        $dejaReservee = $this->service->reservations($commandeId)->isNotEmpty();

        $reservations = $this->service->reserver($commandeId, (string) $donnees['marchand_id'], $donnees['lignes']);

        return response()->json([
            'commande_client_id' => $commandeId,
            'reservations' => ReservationClientResource::collection($reservations)->resolve($request),
        ], $dejaReservee ? 200 : 201);
    }

    public function liberer(Request $request, string $commandeClientId): JsonResponse
    {
        $resultat = $this->service->liberer($commandeClientId);

        return response()->json([
            'commande_client_id' => $resultat['commande_client_id'],
            'liberees' => $resultat['liberees'],
            'reservations' => ReservationClientResource::collection($resultat['reservations'])->resolve($request),
        ]);
    }

    public function perte(Request $request, string $commandeClientId): JsonResponse
    {
        $resultat = $this->service->perte($commandeClientId);

        return response()->json([
            'commande_client_id' => $resultat['commande_client_id'],
            'perdues' => $resultat['perdues'],
            'reservations' => ReservationClientResource::collection($resultat['reservations'])->resolve($request),
        ]);
    }
}
