<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restreint une route à une ou plusieurs valeurs du claim "role".
 * Exemple : ->middleware(['jwt', 'role:admin,responsable'])
 */
class ExigeRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $utilisateur = $request->attributes->get('utilisateur');

        if (! is_array($utilisateur)) {
            return response()->json([
                'erreur' => 'Authentification requise.',
                'code' => 'non_authentifie',
            ], 401);
        }

        if (! in_array($utilisateur['role'], $roles, true)) {
            return response()->json([
                'erreur' => 'Rôle insuffisant pour cette action.',
                'code' => 'role_insuffisant',
            ], 403);
        }

        return $next($request);
    }
}
