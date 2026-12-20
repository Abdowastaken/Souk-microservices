<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreerLivraisonRequest;
use App\Http\Resources\LivraisonResource;
use App\Services\DispatchLivraison;
use App\Services\ServiceLivraisons;
use Illuminate\Http\JsonResponse;

/**
 * Creation d'une mission par un autre service (X-Service-Token).
 * Route interne, jamais exposee par la gateway.
 */
class InterneLivraisonController extends Controller
{
    public function __construct(
        private readonly ServiceLivraisons $service,
        private readonly DispatchLivraison $dispatch,
    ) {}

    public function store(CreerLivraisonRequest $request): JsonResponse
    {
        $donnees = $request->validated();
        $donnees['acteur_role'] = 'service';
        $donnees['commentaire_initial'] = 'Mission creee par un service interne.';

        $livraison = $this->service->creer($donnees);
        $this->dispatch->demarrerSansEchouer((string) $livraison->id);

        return response()->json([
            'livraison' => new LivraisonResource($livraison->fresh(['historique'])),
        ], 201);
    }
}
