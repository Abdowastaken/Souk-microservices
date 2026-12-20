<?php

namespace App\Http\Controllers;

use App\Models\Marche;
use Illuminate\Http\JsonResponse;

/**
 * Lecture d'un marché par un autre service (X-Service-Token) : livraison et
 * commandes en ont besoin pour situer le point de départ d'une course et
 * comparer la ville des livreurs. Jamais exposée par la gateway.
 */
class InterneMarcheController extends Controller
{
    public function montrer(Marche $marche): JsonResponse
    {
        return response()->json([
            'marche' => [
                'id' => (string) $marche->id,
                'nom' => $marche->nom,
                'adresse' => $marche->adresse,
                'ville' => $marche->ville,
                'latitude' => $marche->latitude === null ? null : (float) $marche->latitude,
                'longitude' => $marche->longitude === null ? null : (float) $marche->longitude,
                'statut' => $marche->statut,
            ],
        ]);
    }
}
