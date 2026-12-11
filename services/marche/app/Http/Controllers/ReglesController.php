<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AccesMarche;
use App\Http\Requests\ReglesRequest;
use App\Http\Resources\MarcheResource;
use App\Models\Marche;
use Illuminate\Http\JsonResponse;

/**
 * Règles d'un marché : tolérance de poids et seuils de strikes.
 * Lecture ouverte aux autres services (X-Service-Token) et aux utilisateurs ;
 * écriture réservée au responsable du marché (ou à un admin).
 */
class ReglesController extends Controller
{
    use AccesMarche;

    public function montrer(Marche $marche): JsonResponse
    {
        return response()->json([
            'marche_id' => (string) $marche->id,
            'tolerance_poids_pct' => $marche->tolerance_poids_pct,
            'seuil_alerte_strikes' => $marche->seuil_alerte_strikes,
            'seuil_suspension_strikes' => $marche->seuil_suspension_strikes,
            'duree_strike_mois' => $marche->duree_strike_mois,
            'statut' => $marche->statut,
        ]);
    }

    public function modifier(ReglesRequest $request, Marche $marche): JsonResponse
    {
        if ($refus = $this->accesRefuse($request, (string) $marche->id)) {
            return $refus;
        }

        $marche->update($request->validated());

        return response()->json([
            'marche' => new MarcheResource($marche->fresh()),
        ]);
    }
}
