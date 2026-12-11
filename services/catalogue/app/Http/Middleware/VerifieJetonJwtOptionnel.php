<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Variante publique de VerifieJetonJwt : sans jeton, la requête continue en
 * anonyme (listing public des offres) ; avec un jeton, les claims sont exposés.
 * Un jeton invalide est refusé, jamais ignoré silencieusement.
 */
class VerifieJetonJwtOptionnel
{
    public function handle(Request $request, Closure $next): Response
    {
        $jeton = $request->bearerToken();

        if (! $jeton) {
            return $next($request);
        }

        try {
            $charge = JWTAuth::setToken($jeton)->getPayload();
        } catch (\Throwable) {
            return response()->json([
                'erreur' => 'Jeton invalide ou expiré.',
                'code' => 'jeton_invalide',
            ], 401);
        }

        $request->attributes->set('utilisateur', [
            'id' => (string) $charge->get('sub'),
            'role' => (string) $charge->get('role'),
            'marche_id' => $charge->get('marche_id') !== null ? (string) $charge->get('marche_id') : null,
            'statut' => (string) $charge->get('statut'),
        ]);

        return $next($request);
    }
}
