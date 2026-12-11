<?php

namespace App\Http\Controllers;

use App\Http\Requests\RefuserFournisseurRequest;
use App\Http\Resources\FournisseurResource;
use App\Models\Fournisseur;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Validation des dossiers fournisseurs par un administrateur.
 */
class AdminFournisseurController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'statut' => ['nullable', 'in:en_attente,valide,refuse'],
        ]);

        $statut = $filtres['statut'] ?? 'en_attente';

        $fournisseurs = Fournisseur::with('utilisateur')
            ->where('statut_validation', $statut)
            ->orderBy('created_at')
            ->get();

        return response()->json([
            'statut' => $statut,
            'fournisseurs' => FournisseurResource::collection($fournisseurs)->resolve($request),
        ]);
    }

    public function valider(Request $request, Fournisseur $fournisseur): JsonResponse
    {
        if ($fournisseur->statut_validation !== 'valide') {
            $fournisseur->update([
                'statut_validation' => 'valide',
                'valide_par' => UtilisateurConnecte::id($request),
                'date_validation' => now(),
                'motif_refus' => null,
            ]);
        }

        return response()->json([
            'fournisseur' => new FournisseurResource($fournisseur->fresh('utilisateur')),
        ]);
    }

    public function refuser(RefuserFournisseurRequest $request, Fournisseur $fournisseur): JsonResponse
    {
        $fournisseur->update([
            'statut_validation' => 'refuse',
            'valide_par' => UtilisateurConnecte::id($request),
            'date_validation' => now(),
            'motif_refus' => $request->validated()['motif_refus'],
        ]);

        return response()->json([
            'fournisseur' => new FournisseurResource($fournisseur->fresh('utilisateur')),
        ]);
    }
}
