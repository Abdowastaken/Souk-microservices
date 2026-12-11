<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accepte soit un jeton de service (appel interne de commandes), soit un JWT
 * d'utilisateur. Utilisé par la consultation des règles d'un marché.
 */
class VerifieServiceOuJwt
{
    public function __construct(private readonly VerifieJetonJwt $verifieJeton) {}

    public function handle(Request $request, Closure $next): Response
    {
        $attendu = (string) config('souk.service_token');
        $fourni = (string) $request->header('X-Service-Token', '');

        if ($attendu !== '' && $fourni !== '' && hash_equals($attendu, $fourni)) {
            $request->attributes->set('service', true);

            return $next($request);
        }

        return $this->verifieJeton->handle($request, $next);
    }
}
