<?php

namespace App\Http\Controllers;

use App\Http\Requests\OffresLotRequest;
use App\Http\Resources\OffreResource;
use App\Models\Offre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Routes internes destinées aux autres services (X-Service-Token).
 * commandes y lit les offres pour figer produit_nom et prix_kg.
 */
class InterneOffreController extends Controller
{
    public function lot(OffresLotRequest $request): JsonResponse
    {
        /** @var array<int, int|string> $ids */
        $ids = $request->validated()['offre_ids'];

        $offres = Offre::query()
            ->with('produit')
            ->whereIn('id', $ids)
            ->get();

        return response()->json([
            'offres' => OffreResource::collection($offres)->resolve($request),
        ]);
    }

    public function montrer(string $offre, Request $request): JsonResponse
    {
        $modele = Offre::query()->with('produit')->find($offre);

        if (! $modele) {
            return response()->json([
                'erreur' => 'Offre introuvable.',
                'code' => 'offre_introuvable',
            ], 404);
        }

        return response()->json(['offre' => new OffreResource($modele)]);
    }
}
