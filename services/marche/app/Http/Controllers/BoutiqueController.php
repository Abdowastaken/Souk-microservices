<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AccesMarche;
use App\Http\Requests\BoutiqueRequest;
use App\Http\Resources\BoutiqueResource;
use App\Models\Boutique;
use App\Models\Marche;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Boutiques d'un marché. Le statut suit l'affectation : une boutique affectée
 * à un marchand est "occupee", une boutique sans marchand est "libre".
 */
class BoutiqueController extends Controller
{
    use AccesMarche;

    public function index(Request $request, Marche $marche): JsonResponse
    {
        if ($refus = $this->accesRefuse($request, (string) $marche->id)) {
            return $refus;
        }

        $boutiques = $marche->boutiques()->orderBy('numero')->get();

        return response()->json([
            'boutiques' => BoutiqueResource::collection($boutiques)->resolve($request),
        ]);
    }

    public function store(BoutiqueRequest $request, Marche $marche): JsonResponse
    {
        if ($refus = $this->accesRefuse($request, (string) $marche->id)) {
            return $refus;
        }

        $donnees = $request->validated();
        $donnees['statut'] = ($donnees['marchand_id'] ?? null) !== null
            ? 'occupee'
            : ($donnees['statut'] ?? 'libre');

        $boutique = $marche->boutiques()->create($donnees);

        return response()->json(['boutique' => new BoutiqueResource($boutique)], 201);
    }

    public function update(BoutiqueRequest $request, Boutique $boutique): JsonResponse
    {
        if ($refus = $this->accesRefuse($request, (string) $boutique->marche_id)) {
            return $refus;
        }

        $donnees = $request->validated();

        if ($request->has('marchand_id')) {
            $donnees['statut'] = ($donnees['marchand_id'] ?? null) !== null ? 'occupee' : 'libre';
        }

        if (($donnees['statut'] ?? $boutique->statut) === 'libre') {
            $donnees['marchand_id'] = null;
        }

        $boutique->update($donnees);

        return response()->json(['boutique' => new BoutiqueResource($boutique->fresh())]);
    }
}
