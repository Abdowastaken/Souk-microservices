<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangerMotDePasseRequest;
use App\Http\Requests\ConsentementRequest;
use App\Http\Requests\ModifierProfilClientRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Espace du client connecté (/api/auth/moi/*, rôle client uniquement) :
 * coordonnées et profil d'analyse, mot de passe, consentement.
 * Le CIN et son hash ne sortent jamais (UtilisateurResource).
 */
class ProfilClientController extends Controller
{
    public function modifier(ModifierProfilClientRequest $request): JsonResponse
    {
        $utilisateur = $this->clientConnecte($request);

        if ($utilisateur instanceof JsonResponse) {
            return $utilisateur;
        }

        $donnees = $request->validated();
        $compte = Arr::only($donnees, ModifierProfilClientRequest::CHAMPS_COMPTE);
        $profil = Arr::only($donnees['client'] ?? [], ModifierProfilClientRequest::CHAMPS_PROFIL);

        DB::transaction(function () use ($utilisateur, $compte, $profil) {
            if ($compte !== []) {
                $utilisateur->update($compte);
            }

            if ($profil !== []) {
                $utilisateur->client->update($profil);
            }
        });

        return response()->json([
            'utilisateur' => new UtilisateurResource($utilisateur->fresh(Utilisateur::PROFILS)),
        ]);
    }

    /**
     * JWT stateless : les jetons déjà émis restent valides jusqu'à expiration
     * (pas de blacklist, voir config/jwt.php).
     */
    public function changerMotDePasse(ChangerMotDePasseRequest $request): JsonResponse
    {
        $utilisateur = $this->clientConnecte($request);

        if ($utilisateur instanceof JsonResponse) {
            return $utilisateur;
        }

        $utilisateur->update(['mot_de_passe' => $request->validated()['mot_de_passe']]);

        return response()->json([
            'statut' => 'mot_de_passe_modifie',
        ]);
    }

    public function consentement(ConsentementRequest $request): JsonResponse
    {
        $utilisateur = $this->clientConnecte($request);

        if ($utilisateur instanceof JsonResponse) {
            return $utilisateur;
        }

        $utilisateur->client->update([
            'consentement_donnees' => (bool) $request->validated()['consentement_donnees'],
            'date_consentement' => now(),
        ]);

        return response()->json([
            'utilisateur' => new UtilisateurResource($utilisateur->fresh(Utilisateur::PROFILS)),
        ]);
    }

    /**
     * Compte du jeton, avec son profil client (créé à l'inscription).
     */
    private function clientConnecte(Request $request): Utilisateur|JsonResponse
    {
        $utilisateur = Utilisateur::with('client')->find(UtilisateurConnecte::id($request));

        if (! $utilisateur) {
            return response()->json([
                'erreur' => 'Compte introuvable.',
                'code' => 'compte_introuvable',
            ], 404);
        }

        if (! $utilisateur->client) {
            return response()->json([
                'erreur' => 'Aucun profil client n\'est associé à ce compte.',
                'code' => 'profil_client_absent',
            ], 404);
        }

        return $utilisateur;
    }
}
