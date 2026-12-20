<?php

namespace App\Http\Controllers;

use App\Http\Requests\LignePanierRequest;
use App\Http\Requests\ValiderPanierRequest;
use App\Http\Resources\CommandeClientResource;
use App\Services\ServiceCommandesClient;
use App\Services\ServicePanier;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Panier du client connecté (/api/commandes/client/panier), repris de
 * b70cf22. Toutes les routes sont réservées au rôle client et ne touchent
 * que son propre panier.
 */
class PanierClientController extends Controller
{
    public function __construct(
        private readonly ServicePanier $panier,
        private readonly ServiceCommandesClient $commandes,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['panier' => $this->panier->contenu(UtilisateurConnecte::id($request))]);
    }

    public function ajouter(LignePanierRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        return response()->json([
            'panier' => $this->panier->ajouter(
                UtilisateurConnecte::id($request),
                (string) $donnees['stock_id'],
                (string) $donnees['quantite_kg'],
            ),
        ], 201);
    }

    public function modifier(LignePanierRequest $request, string $stock): JsonResponse
    {
        return response()->json([
            'panier' => $this->panier->modifier(
                UtilisateurConnecte::id($request),
                $stock,
                (string) $request->validated('quantite_kg'),
            ),
        ]);
    }

    public function retirer(Request $request, string $stock): JsonResponse
    {
        return response()->json(['panier' => $this->panier->retirer(UtilisateurConnecte::id($request), $stock)]);
    }

    public function vider(Request $request): JsonResponse
    {
        return response()->json(['panier' => $this->panier->vider(UtilisateurConnecte::id($request))]);
    }

    public function valider(ValiderPanierRequest $request): JsonResponse
    {
        $commandes = $this->commandes->valider(UtilisateurConnecte::id($request), $request->validated());

        // « commande » : la première, gardée pour les clients qui n'attendent
        // qu'une commande ; « commandes » : une par marchand du panier.
        return response()->json([
            'commande' => new CommandeClientResource($commandes[0]),
            'commandes' => CommandeClientResource::collection($commandes),
        ], 201);
    }
}
