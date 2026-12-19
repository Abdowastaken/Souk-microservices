<?php

namespace App\Http\Controllers;

use App\Http\Requests\RefuserLivreurRequest;
use App\Http\Resources\LivreurResource;
use App\Models\Livreur;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Validation des livreurs par un administrateur (tous les marchés) ou par un
 * responsable (uniquement les livreurs rattachés à son marché).
 */
class LivreurValidationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'statut' => ['nullable', 'in:en_attente,valide,refuse'],
        ]);

        $statut = $filtres['statut'] ?? 'en_attente';

        $requete = Livreur::with('utilisateur')
            ->where('statut_validation', $statut)
            ->orderBy('created_at');

        if (! UtilisateurConnecte::estAdmin($request)) {
            $marcheId = UtilisateurConnecte::marcheId($request);

            if ($marcheId === null) {
                return self::refusHorsPerimetre();
            }

            $requete->whereHas('utilisateur', fn ($q) => $q->where('marche_id', $marcheId));
        }

        return response()->json([
            'statut' => $statut,
            'livreurs' => LivreurResource::collection($requete->get())->resolve($request),
        ]);
    }

    public function valider(Request $request, Livreur $livreur): JsonResponse
    {
        if (! self::estDansPerimetre($request, $livreur)) {
            return self::refusHorsPerimetre();
        }

        if ($livreur->statut_validation !== 'valide') {
            $livreur->update([
                'statut_validation' => 'valide',
                'valide_par' => UtilisateurConnecte::id($request),
                'date_validation' => now(),
                'motif_refus' => null,
            ]);
        }

        return response()->json([
            'livreur' => new LivreurResource($livreur->fresh('utilisateur')),
        ]);
    }

    /**
     * Le périmètre est contrôlé par RefuserLivreurRequest::authorize(), avant
     * la validation du motif.
     */
    public function refuser(RefuserLivreurRequest $request, Livreur $livreur): JsonResponse
    {
        $livreur->update([
            'statut_validation' => 'refuse',
            'valide_par' => UtilisateurConnecte::id($request),
            'date_validation' => now(),
            'motif_refus' => $request->validated()['motif_refus'],
        ]);

        return response()->json([
            'livreur' => new LivreurResource($livreur->fresh('utilisateur')),
        ]);
    }

    /**
     * Un admin traite tous les livreurs ; un responsable uniquement ceux dont
     * le compte est rattaché à son marché.
     */
    public static function estDansPerimetre(Request $request, Livreur $livreur): bool
    {
        if (UtilisateurConnecte::estAdmin($request)) {
            return true;
        }

        $marcheId = $livreur->utilisateur?->marche_id;

        return $marcheId !== null && UtilisateurConnecte::peutAccederAuMarche($request, (string) $marcheId);
    }

    public static function refusHorsPerimetre(): JsonResponse
    {
        return response()->json([
            'erreur' => 'Ce livreur n\'est pas rattaché à votre marché.',
            'code' => 'hors_perimetre',
        ], 403);
    }
}
