<?php

namespace App\Http\Controllers;

use App\Http\Resources\FournisseurResource;
use App\Models\Fournisseur;
use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;

/**
 * Routes /interne/* (appels serveur à serveur, protégées par SERVICE_TOKEN).
 * catalogue s'en sert pour connaître le statut de validation d'un fournisseur
 * et convertir un utilisateur en fournisseur sans jamais lire cette base.
 */
class InterneFournisseurController extends Controller
{
    public function montrer(Fournisseur $fournisseur): JsonResponse
    {
        return response()->json([
            'fournisseur' => new FournisseurResource($fournisseur),
        ]);
    }

    public function parUtilisateur(string $utilisateurId): JsonResponse
    {
        $utilisateur = Utilisateur::find($utilisateurId);

        if (! $utilisateur) {
            return response()->json([
                'erreur' => 'Utilisateur introuvable.',
                'code' => 'utilisateur_introuvable',
            ], 404);
        }

        $fournisseur = $utilisateur->fournisseur;

        if (! $fournisseur) {
            return response()->json([
                'erreur' => 'Cet utilisateur n’a pas de profil fournisseur.',
                'code' => 'profil_fournisseur_absent',
            ], 404);
        }

        return response()->json([
            'fournisseur' => new FournisseurResource($fournisseur),
        ]);
    }
}
