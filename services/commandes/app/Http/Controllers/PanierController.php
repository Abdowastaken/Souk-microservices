<?php

namespace App\Http\Controllers;

use App\Http\Requests\LignePanierRequest;
use App\Http\Requests\ValiderPanierRequest;
use App\Http\Resources\CommandeResource;
use App\Services\ServicePanier;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Panier du client connecté (/api/commandes/panier).
 * Toutes les routes sont réservées au rôle client et ne touchent que son panier.
 */
class PanierController extends Controller
{
    public function __construct(private readonly ServicePanier $service) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['panier' => $this->service->contenu(UtilisateurConnecte::id($request))]);
    }

    public function ajouter(LignePanierRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $panier = $this->service->ajouter(
            UtilisateurConnecte::id($request),
            (string) $donnees['offre_id'],
            (string) $donnees['quantite_kg'],
        );

        return response()->json(['panier' => $panier], 201);
    }

    public function modifier(LignePanierRequest $request, string $offre): JsonResponse
    {
        $donnees = $request->validated();

        $panier = $this->service->modifier(
            UtilisateurConnecte::id($request),
            $offre,
            (string) $donnees['quantite_kg'],
        );

        return response()->json(['panier' => $panier]);
    }

    public function retirer(Request $request, string $offre): JsonResponse
    {
        return response()->json([
            'panier' => $this->service->retirer(UtilisateurConnecte::id($request), $offre),
        ]);
    }

    public function vider(Request $request): JsonResponse
    {
        return response()->json(['panier' => $this->service->vider(UtilisateurConnecte::id($request))]);
    }

    public function valider(ValiderPanierRequest $request): JsonResponse
    {
        $commandes = $this->service->valider(UtilisateurConnecte::id($request), $request->validated());

        return response()->json([
            'commandes' => CommandeResource::collection($commandes)->resolve($request),
        ], 201);
    }
}
