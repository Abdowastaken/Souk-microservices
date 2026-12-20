<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarcheRequest;
use App\Http\Resources\MarcheResource;
use App\Models\Marche;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Création et gestion des marchés.
 * Un admin voit tous les marchés ; un responsable ne voit que le sien.
 */
class MarcheController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $marches = Marche::query()
            ->when(
                ! UtilisateurConnecte::estAdmin($request),
                fn ($q) => $q->where('id', (string) UtilisateurConnecte::marcheId($request)),
            )
            ->orderBy('id')
            ->get();

        return response()->json([
            'marches' => MarcheResource::collection($marches)->resolve($request),
        ]);
    }

    /**
     * Liste publique minimale : uniquement les marchés actifs, sans le
     * responsable ni les règles internes. Les coordonnées (lieu public)
     * centrent la carte de l'inscription et du choix de destination.
     */
    public function publics(): JsonResponse
    {
        $marches = Marche::query()
            ->where('statut', 'actif')
            ->orderBy('nom')
            ->get(['id', 'nom', 'ville', 'latitude', 'longitude']);

        return response()->json([
            'marches' => $marches->map(fn (Marche $marche) => [
                'id' => (string) $marche->id,
                'nom' => $marche->nom,
                'ville' => $marche->ville,
                'latitude' => $marche->latitude === null ? null : (float) $marche->latitude,
                'longitude' => $marche->longitude === null ? null : (float) $marche->longitude,
            ])->values(),
        ]);
    }

    public function store(MarcheRequest $request): JsonResponse
    {
        $marche = Marche::create($request->validated());

        // refresh() : récupère les valeurs par défaut posées par MySQL
        // (tolérance, seuils, statut) absentes de l'instance créée.
        return response()->json(['marche' => new MarcheResource($marche->refresh())], 201);
    }

    public function show(Request $request, Marche $marche): JsonResponse
    {
        if (! UtilisateurConnecte::peutAccederAuMarche($request, (string) $marche->id)) {
            return response()->json([
                'erreur' => 'Vous ne pouvez consulter que votre propre marché.',
                'code' => 'acces_marche_refuse',
            ], 403);
        }

        return response()->json(['marche' => new MarcheResource($marche)]);
    }

    public function update(MarcheRequest $request, Marche $marche): JsonResponse
    {
        $marche->update($request->validated());

        return response()->json(['marche' => new MarcheResource($marche->fresh())]);
    }
}
