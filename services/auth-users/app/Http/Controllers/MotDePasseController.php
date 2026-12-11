<?php

namespace App\Http\Controllers;

use App\Http\Requests\OubliMotDePasseRequest;
use App\Http\Requests\ReinitialiserMotDePasseRequest;
use App\Models\ReinitialisationMotDePasse;
use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Réinitialisation de mot de passe via reinitialisations_mot_de_passe.
 * Le jeton est à usage unique, haché en base et valable une heure.
 */
class MotDePasseController extends Controller
{
    private const DUREE_VALIDITE_MINUTES = 60;

    public function oublier(OubliMotDePasseRequest $request): JsonResponse
    {
        $telephone = $request->validated()['telephone'];
        $utilisateur = Utilisateur::where('telephone', $telephone)->first();

        $reponse = [
            'message' => 'Si ce numéro correspond à un compte, un jeton de réinitialisation a été généré.',
        ];

        if (! $utilisateur) {
            // Réponse identique pour ne pas révéler l'existence d'un compte.
            return response()->json($reponse);
        }

        $jetonClair = Str::random(40);

        ReinitialisationMotDePasse::updateOrCreate(
            ['telephone' => $telephone],
            ['token' => Hash::make($jetonClair), 'created_at' => now()],
        );

        Log::info('Jeton de réinitialisation généré.', ['telephone' => $telephone]);

        if (config('souk.expose_jeton_reinitialisation')) {
            // Aucun canal SMS en phase 2 : le jeton est renvoyé en développement.
            $reponse['jeton_reinitialisation'] = $jetonClair;
        }

        return response()->json($reponse);
    }

    public function reinitialiser(ReinitialiserMotDePasseRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $demande = ReinitialisationMotDePasse::find($donnees['telephone']);

        if (! $demande || ! Hash::check($donnees['jeton'], $demande->token)) {
            return response()->json([
                'erreur' => 'Jeton de réinitialisation invalide ou expiré.',
                'code' => 'jeton_reinitialisation_invalide',
            ], 422);
        }

        if ($demande->created_at !== null
            && $demande->created_at->lt(now()->subMinutes(self::DUREE_VALIDITE_MINUTES))) {
            $demande->delete();

            return response()->json([
                'erreur' => 'Jeton de réinitialisation expiré.',
                'code' => 'jeton_reinitialisation_expire',
            ], 422);
        }

        $utilisateur = Utilisateur::where('telephone', $donnees['telephone'])->first();

        if (! $utilisateur) {
            return response()->json([
                'erreur' => 'Compte introuvable.',
                'code' => 'compte_introuvable',
            ], 404);
        }

        DB::transaction(function () use ($utilisateur, $demande, $donnees) {
            $utilisateur->forceFill(['mot_de_passe' => $donnees['nouveau_mot_de_passe']])->save();
            $demande->delete();
        });

        return response()->json([
            'statut' => 'mot_de_passe_reinitialise',
            'message' => 'Le mot de passe a été réinitialisé. Vous pouvez vous connecter.',
        ]);
    }
}
