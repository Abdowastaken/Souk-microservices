<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vérifie un jeton JWT émis par auth-users et expose ses claims dans la requête.
 *
 * Aucun accès à une table utilisateurs n'est nécessaire : les services sont
 * stateless et valident la signature avec le JWT_SECRET partagé.
 */
class VerifieJetonJwt
{
    public function handle(Request $request, Closure $next): Response
    {
        $jeton = $request->bearerToken();

        if (! $jeton) {
            return response()->json([
                'erreur' => 'Jeton d’authentification manquant.',
                'code' => 'jeton_manquant',
            ], 401);
        }

        try {
            $charge = JWTAuth::setToken($jeton)->getPayload();
        } catch (\Throwable) {
            return response()->json([
                'erreur' => 'Jeton invalide ou expiré.',
                'code' => 'jeton_invalide',
            ], 401);
        }

        $utilisateur = [
            'id' => (string) $charge->get('sub'),
            'role' => (string) $charge->get('role'),
            'marche_id' => $charge->get('marche_id') !== null ? (string) $charge->get('marche_id') : null,
            'statut' => (string) $charge->get('statut'),
        ];

        if ($utilisateur['statut'] !== 'actif') {
            return response()->json([
                'erreur' => 'Ce compte est suspendu.',
                'code' => 'compte_suspendu',
            ], 403);
        }

        $request->attributes->set('utilisateur', $utilisateur);

        return $next($request);
    }
}
