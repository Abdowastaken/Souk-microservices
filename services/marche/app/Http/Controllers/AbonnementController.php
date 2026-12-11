<?php

namespace App\Http\Controllers;

use App\Http\Requests\AbonnementRequest;
use App\Http\Resources\AbonnementResource;
use App\Models\Abonnement;
use App\Models\Marche;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Abonnements mensuels d'un marché (admin uniquement).
 */
class AbonnementController extends Controller
{
    public function index(Request $request, Marche $marche): JsonResponse
    {
        $abonnements = $marche->abonnements()->orderByDesc('date_debut')->get();

        return response()->json([
            'abonnements' => AbonnementResource::collection($abonnements)->resolve($request),
        ]);
    }

    public function store(AbonnementRequest $request, Marche $marche): JsonResponse
    {
        $abonnement = $marche->abonnements()->create($request->validated());

        return response()->json(['abonnement' => new AbonnementResource($abonnement)], 201);
    }

    public function update(AbonnementRequest $request, Abonnement $abonnement): JsonResponse
    {
        $abonnement->update($request->validated());

        return response()->json(['abonnement' => new AbonnementResource($abonnement->fresh())]);
    }
}
