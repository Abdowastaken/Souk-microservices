<?php

namespace App\Http\Controllers;

use App\Exceptions\ConflitMetier;
use App\Http\Requests\CreerLivraisonRequest;
use App\Http\Requests\FiltresLivraisonRequest;
use App\Http\Requests\SignalerEchecRequest;
use App\Http\Resources\LivraisonResource;
use App\Models\Livraison;
use App\Services\ServiceLivraisons;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Missions de livraison (/api/livraison).
 *
 * Le livreur consulte les missions disponibles, accepte, demarre, cloture
 * ou signale un echec. Le client, le livreur assigne et l'admin consultent
 * le suivi. L'admin peut creer une mission manuellement.
 */
class LivraisonController extends Controller
{
    public function __construct(private readonly ServiceLivraisons $service) {}

    public function index(FiltresLivraisonRequest $request): JsonResponse
    {
        $filtres = $request->validated();

        $requete = Livraison::query()->orderByDesc('id');

        if (! UtilisateurConnecte::estAdmin($request)) {
            $requete->where('livreur_id', UtilisateurConnecte::id($request));
        }

        if (isset($filtres['statut'])) {
            $requete->where('statut', $filtres['statut']);
        }

        if (isset($filtres['marche_id'])) {
            $requete->where('marche_id', (string) $filtres['marche_id']);
        }

        if (isset($filtres['commande_id'])) {
            $requete->where('commande_id', (string) $filtres['commande_id']);
        }

        return response()->json([
            'livraisons' => LivraisonResource::collection($requete->get())->resolve($request),
        ]);
    }

    public function disponibles(FiltresLivraisonRequest $request): JsonResponse
    {
        $filtres = $request->validated();

        $requete = Livraison::query()
            ->where('statut', 'a_affecter')
            ->whereNull('livreur_id')
            ->orderByDesc('id');

        if (isset($filtres['marche_id'])) {
            $requete->where('marche_id', (string) $filtres['marche_id']);
        }

        if (isset($filtres['commande_id'])) {
            $requete->where('commande_id', (string) $filtres['commande_id']);
        }

        return response()->json([
            'livraisons' => LivraisonResource::collection($requete->get())->resolve($request),
        ]);
    }

    public function show(Request $request, Livraison $livraison): JsonResponse
    {
        $this->exigerConsultation($request, $livraison);

        return response()->json([
            'livraison' => new LivraisonResource($livraison->load('historique')),
        ]);
    }

    public function parCommande(Request $request, string $commande_id): JsonResponse
    {
        /** @var Livraison $livraison */
        $livraison = Livraison::query()
            ->where('commande_id', $commande_id)
            ->firstOrFail();

        $this->exigerConsultation($request, $livraison);

        return response()->json([
            'livraison' => new LivraisonResource($livraison->load('historique')),
        ]);
    }

    public function store(CreerLivraisonRequest $request): JsonResponse
    {
        $donnees = $request->validated();
        $donnees['acteur_id'] = UtilisateurConnecte::id($request);
        $donnees['acteur_role'] = UtilisateurConnecte::role($request) ?: 'admin';

        $livraison = $this->service->creer($donnees);

        return response()->json([
            'livraison' => new LivraisonResource($livraison),
        ], 201);
    }

    public function accepter(Request $request, Livraison $livraison): JsonResponse
    {
        $livraison = $this->service->accepter($livraison, UtilisateurConnecte::id($request));

        return $this->reponse($livraison);
    }

    public function demarrer(Request $request, Livraison $livraison): JsonResponse
    {
        $livraison = $this->service->demarrer($livraison, UtilisateurConnecte::id($request));

        return $this->reponse($livraison);
    }

    public function livrer(Request $request, Livraison $livraison): JsonResponse
    {
        $livraison = $this->service->livrer($livraison, UtilisateurConnecte::id($request));

        return $this->reponse($livraison);
    }

    public function signalerEchec(SignalerEchecRequest $request, Livraison $livraison): JsonResponse
    {
        $livraison = $this->service->signalerEchec(
            $livraison,
            UtilisateurConnecte::id($request),
            (string) $request->validated()['motif'],
        );

        return $this->reponse($livraison);
    }

    private function reponse(Livraison $livraison): JsonResponse
    {
        return response()->json([
            'livraison' => new LivraisonResource($livraison),
        ]);
    }

    private function exigerConsultation(Request $request, Livraison $livraison): void
    {
        $utilisateur = UtilisateurConnecte::depuis($request);
        $role = (string) ($utilisateur['role'] ?? '');
        $id = (string) ($utilisateur['id'] ?? '');

        if ($role === 'admin') {
            return;
        }

        if ($role === 'client' && (string) $livraison->client_id === $id) {
            return;
        }

        if ($role === 'livreur') {
            if ((string) $livraison->livreur_id === $id) {
                return;
            }

            if ($livraison->livreur_id === null && $livraison->statut === 'a_affecter') {
                return;
            }
        }

        throw new ConflitMetier(
            'Vous n’avez pas acces a cette livraison.',
            'acces_refuse',
            403,
        );
    }
}
