<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protège les routes /interne/* et les endpoints de réservation destinés aux
 * autres services : en-tête "X-Service-Token" comparé en temps constant au
 * SERVICE_TOKEN partagé. Ces routes ne passent jamais par la gateway publique.
 */
class VerifieJetonService
{
    public function handle(Request $request, Closure $next): Response
    {
        $attendu = (string) config('souk.service_token');
        $fourni = (string) $request->header('X-Service-Token', '');

        if ($attendu === '' || $fourni === '' || ! hash_equals($attendu, $fourni)) {
            return response()->json([
                'erreur' => 'Jeton de service absent ou invalide.',
                'code' => 'jeton_service_invalide',
            ], 401);
        }

        $request->attributes->set('service', true);

        return $next($request);
    }
}
