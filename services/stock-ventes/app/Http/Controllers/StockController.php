<?php

namespace App\Http\Controllers;

use App\Exceptions\ConflitMetier;
use App\Http\Requests\MouvementStockRequest;
use App\Http\Requests\StockRequest;
use App\Http\Resources\MouvementStockResource;
use App\Http\Resources\StockResource;
use App\Models\Stock;
use App\Services\ServiceStocks;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stocks du marchand connecté : consultation, alertes, paramètres et
 * mouvements manuels (pertes, ajustements).
 */
class StockController extends Controller
{
    public function __construct(private readonly ServiceStocks $service) {}

    public function index(Request $request): JsonResponse
    {
        $stocks = Stock::query()
            ->where('marchand_id', UtilisateurConnecte::id($request))
            ->orderBy('produit_nom')
            ->get();

        return response()->json([
            'stocks' => StockResource::collection($stocks)->resolve($request),
            'alertes' => $stocks->filter(fn (Stock $stock) => $stock->sousSeuil())->count(),
        ]);
    }

    public function alertes(Request $request): JsonResponse
    {
        $stocks = $this->service->stocksSousSeuil(UtilisateurConnecte::id($request));

        return response()->json([
            'alertes' => StockResource::collection($stocks)->resolve($request),
        ]);
    }

    public function update(StockRequest $request, Stock $stock): JsonResponse
    {
        $this->exigerProprietaire($request, $stock);

        $donnees = $request->validated();

        // Le marché du stock suit celui du marchand (claim marche_id du JWT).
        if (UtilisateurConnecte::marcheId($request) !== null) {
            $donnees['marche_id'] = (string) UtilisateurConnecte::marcheId($request);
        }

        return response()->json([
            'stock' => new StockResource($this->service->mettreAJour($stock, $donnees)),
        ]);
    }

    public function mouvement(MouvementStockRequest $request, Stock $stock): JsonResponse
    {
        $this->exigerProprietaire($request, $stock);

        $resultat = $this->service->mouvement($stock, $request->validated());

        return response()->json([
            'stock' => new StockResource($resultat['stock']),
            'mouvement' => new MouvementStockResource($resultat['mouvement']),
        ], 201);
    }

    private function exigerProprietaire(Request $request, Stock $stock): void
    {
        if ((string) $stock->marchand_id !== UtilisateurConnecte::id($request)) {
            throw new ConflitMetier('Ce stock appartient à un autre marchand.', 'acces_refuse', 403);
        }
    }
}
