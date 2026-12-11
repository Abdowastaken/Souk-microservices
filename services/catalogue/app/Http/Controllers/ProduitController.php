<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProduitRequest;
use App\Http\Resources\ProduitResource;
use App\Models\Produit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Référentiel produits du catalogue (admin / responsable).
 */
class ProduitController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'categorie' => ['nullable', 'in:legume,fruit,autre'],
            'actif' => ['nullable', 'boolean'],
        ]);

        $produits = Produit::query()
            ->when($filtres['categorie'] ?? null, fn ($q, $categorie) => $q->where('categorie', $categorie))
            ->when(
                array_key_exists('actif', $filtres) && $filtres['actif'] !== null,
                fn ($q) => $q->where('actif', (bool) $filtres['actif']),
            )
            ->orderBy('nom')
            ->get();

        return response()->json([
            'produits' => ProduitResource::collection($produits)->resolve($request),
        ]);
    }

    public function store(ProduitRequest $request): JsonResponse
    {
        $produit = Produit::create($request->validated() + ['actif' => true]);

        return response()->json(['produit' => new ProduitResource($produit)], 201);
    }

    public function update(ProduitRequest $request, Produit $produit): JsonResponse
    {
        $produit->update($request->validated());

        return response()->json(['produit' => new ProduitResource($produit->fresh())]);
    }

    public function destroy(Produit $produit): JsonResponse
    {
        $produit->delete();

        return response()->json(['statut' => 'produit_supprime', 'produit_id' => (string) $produit->id]);
    }
}
