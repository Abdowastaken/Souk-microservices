<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConnexionRequest;
use App\Http\Requests\InscriptionRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

/**
 * Inscription, connexion et profil. Authentification stateless : aucun état de
 * session n'est conservé, le client présente son JWT à chaque requête.
 */
class AuthController extends Controller
{
    public function inscription(InscriptionRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $utilisateur = DB::transaction(function () use ($donnees) {
            $utilisateur = Utilisateur::create([
                'nom' => $donnees['nom'],
                'prenom' => $donnees['prenom'] ?? null,
                'date_naissance' => $donnees['date_naissance'] ?? null,
                'sexe' => $donnees['sexe'] ?? null,
                'cin' => $donnees['cin'] ?? null,
                'telephone' => $donnees['telephone'],
                'email' => $donnees['email'] ?? null,
                'adresse' => $donnees['adresse'] ?? null,
                'ville' => $donnees['ville'] ?? null,
                'mot_de_passe' => $donnees['mot_de_passe'],
                'role' => $donnees['role'],
                'marche_id' => $donnees['role'] === 'marchand' ? $donnees['marche_id'] : null,
                'statut' => 'actif',
            ]);

            if ($utilisateur->role === 'fournisseur') {
                $profil = $donnees['fournisseur'];

                $utilisateur->fournisseur()->create([
                    'type' => $profil['type'],
                    'ville' => $profil['ville'],
                    'adresse' => $profil['adresse'] ?? null,
                    'superficie_ha' => $profil['superficie_ha'] ?? null,
                    'cultures_principales' => $profil['cultures_principales'] ?? null,
                    'statut_validation' => 'en_attente',
                ]);
            }

            return $utilisateur;
        });

        return response()->json([
            'utilisateur' => new UtilisateurResource($utilisateur->load('fournisseur')),
        ], 201);
    }

    public function connexion(ConnexionRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $utilisateur = $request->filled('telephone')
            ? Utilisateur::where('telephone', $donnees['telephone'])->first()
            : Utilisateur::where('email', $donnees['email'])->first();

        if (! $utilisateur || ! Hash::check($donnees['mot_de_passe'], $utilisateur->mot_de_passe)) {
            return response()->json([
                'erreur' => 'Téléphone/email ou mot de passe incorrect.',
                'code' => 'identifiants_invalides',
            ], 401);
        }

        if ($utilisateur->statut !== 'actif') {
            return response()->json([
                'erreur' => 'Ce compte est suspendu.',
                'code' => 'compte_suspendu',
            ], 403);
        }

        $utilisateur->forceFill(['derniere_connexion' => now()])->save();

        $jeton = JWTAuth::fromUser($utilisateur);

        return response()->json([
            'jeton' => $jeton,
            'type_jeton' => 'Bearer',
            'expire_dans' => (int) config('jwt.ttl') * 60,
            'utilisateur' => new UtilisateurResource($utilisateur->load('fournisseur')),
        ]);
    }

    public function moi(Request $request): JsonResponse
    {
        $utilisateur = Utilisateur::with('fournisseur')->find(UtilisateurConnecte::id($request));

        if (! $utilisateur) {
            return response()->json([
                'erreur' => 'Compte introuvable.',
                'code' => 'compte_introuvable',
            ], 404);
        }

        return response()->json(['utilisateur' => new UtilisateurResource($utilisateur)]);
    }

    /**
     * JWT stateless : la déconnexion consiste à oublier le jeton côté client.
     * Aucune blacklist n'est stockée (voir config/jwt.php).
     */
    public function deconnexion(): JsonResponse
    {
        return response()->json([
            'statut' => 'deconnecte',
            'detail' => 'Le jeton doit être supprimé côté client.',
        ]);
    }
}
