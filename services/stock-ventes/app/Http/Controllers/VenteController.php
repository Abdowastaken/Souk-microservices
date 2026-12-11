<?php

namespace App\Http\Controllers;

use App\Exceptions\ConflitMetier;
use App\Http\Requests\VenteRequest;
use App\Http\Resources\VenteResource;
use App\Models\Vente;
use App\Services\ServiceVentes;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ventes de détail : brouillon, confirmation atomique, annulation.
 */
class VenteController extends Controller
{
    public function __construct(private readonly ServiceVentes $service) {}

    public function index(Request $request): JsonResponse
    {
        $ventes = Vente::query()
            ->with('lignes.stock')
            ->where('marchand_id', UtilisateurConnecte::id($request))
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'ventes' => VenteResource::collection($ventes)->resolve($request),
        ]);
    }

    public function show(Request $request, Vente $vente): JsonResponse
    {
        $this->exigerProprietaire($request, $vente);

        return response()->json([
            'vente' => new VenteResource($vente->load('lignes.stock')),
        ]);
    }

    public function store(VenteRequest $request): JsonResponse
    {
        $vente = $this->service->creerBrouillon(
            UtilisateurConnecte::id($request),
            $request->validated()['lignes'],
        );

        return response()->json(['vente' => new VenteResource($vente)], 201);
    }

    public function confirmer(Request $request, Vente $vente): JsonResponse
    {
        $this->exigerProprietaire($request, $vente);

        return response()->json([
            'vente' => new VenteResource($this->service->confirmer($vente)),
        ]);
    }

    public function annuler(Request $request, Vente $vente): JsonResponse
    {
        $this->exigerProprietaire($request, $vente);

        return response()->json([
            'vente' => new VenteResource($this->service->annuler($vente)),
        ]);
    }

    private function exigerProprietaire(Request $request, Vente $vente): void
    {
        if ((string) $vente->marchand_id !== UtilisateurConnecte::id($request)) {
            throw new ConflitMetier('Cette vente appartient à un autre marchand.', 'acces_refuse', 403);
        }
    }
}
