<?php

namespace App\Http\Controllers;

use App\Http\Requests\DisponibiliteRequest;
use App\Http\Requests\PositionRequest;
use App\Http\Resources\LivraisonResource;
use App\Http\Resources\OffreLivraisonResource;
use App\Models\DisponibiliteLivreur;
use App\Services\DispatchLivraison;
use App\Services\ServiceDisponibilite;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Espace du livreur VALIDÉ (/api/livraison/livreur/*) : disponibilité,
 * position GPS, offre en cours (popup de 30 s), acceptation ou refus, course
 * en cours. Les heures renvoyées viennent du serveur (« maintenant ») : le
 * compte à rebours ne dépend pas de l'horloge du téléphone.
 */
class LivreurController extends Controller
{
    public function __construct(
        private readonly ServiceDisponibilite $disponibilite,
        private readonly DispatchLivraison $dispatch,
    ) {}

    public function disponibilite(Request $request): JsonResponse
    {
        $id = UtilisateurConnecte::id($request);

        return response()->json([
            'disponibilite' => $this->etat($this->disponibilite->etat($id)),
            'course_en_cours' => $this->disponibilite->courseActive($id) !== null,
        ]);
    }

    public function changerDisponibilite(DisponibiliteRequest $request): JsonResponse
    {
        $donnees = $request->validated();
        $etat = $this->disponibilite->changer(
            UtilisateurConnecte::id($request),
            (array) $request->attributes->get('livreur', []),
            (bool) $donnees['disponible'],
            isset($donnees['latitude']) ? (float) $donnees['latitude'] : null,
            isset($donnees['longitude']) ? (float) $donnees['longitude'] : null,
            isset($donnees['precision_m']) ? (float) $donnees['precision_m'] : null,
        );

        return response()->json(['disponibilite' => $this->etat($etat)]);
    }

    public function position(PositionRequest $request): JsonResponse
    {
        $donnees = $request->validated();
        $resultat = $this->disponibilite->position(
            UtilisateurConnecte::id($request),
            (float) $donnees['latitude'],
            (float) $donnees['longitude'],
            (float) $donnees['precision_m'],
        );

        return response()->json([
            'disponibilite' => $this->etat($resultat['etat']),
            'etape' => $resultat['course']?->etape(),
            'proche_signale' => $resultat['proche_signale'],
        ]);
    }

    public function offreEnCours(Request $request): JsonResponse
    {
        $offre = $this->dispatch->offreEnCours(UtilisateurConnecte::id($request));

        return response()->json([
            'offre' => $offre === null ? null : new OffreLivraisonResource($offre),
            'maintenant' => now()->toIso8601String(),
        ]);
    }

    public function accepter(Request $request, string $offre): JsonResponse
    {
        $livraison = $this->dispatch->accepter(
            $offre,
            UtilisateurConnecte::id($request),
            (array) $request->attributes->get('livreur', []),
        );

        return response()->json(['course' => new LivraisonResource($livraison)]);
    }

    public function refuser(Request $request, string $offre): JsonResponse
    {
        $this->dispatch->refuser($offre, UtilisateurConnecte::id($request));

        return response()->json(['offre' => null]);
    }

    public function courseEnCours(Request $request): JsonResponse
    {
        $course = $this->disponibilite->courseActive(UtilisateurConnecte::id($request));

        return response()->json([
            'course' => $course === null ? null : new LivraisonResource($course->load('historique')),
            'delai_attente_client_min' => (int) config('livraison.delai_attente_client_min'),
            'rayon_proche_m' => (int) config('livraison.rayon_proche_m'),
            'maintenant' => now()->toIso8601String(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function etat(?DisponibiliteLivreur $etat): array
    {
        return [
            'disponible' => (bool) ($etat?->disponible ?? false),
            'position_maj_le' => $etat?->position_maj_le?->toIso8601String(),
            'position_recente' => $etat?->positionRecente() ?? false,
            'intervalle_position_s' => 10,
            'position_peremption_s' => (int) config('livraison.position_peremption_s'),
        ];
    }
}
