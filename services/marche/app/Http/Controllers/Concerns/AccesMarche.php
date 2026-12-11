<?php

namespace App\Http\Controllers\Concerns;

use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Portée "marché" : un responsable n'agit que sur son marché, un admin sur tous.
 */
trait AccesMarche
{
    protected function accesRefuse(Request $request, string $marcheId): ?JsonResponse
    {
        if (UtilisateurConnecte::peutAccederAuMarche($request, $marcheId)) {
            return null;
        }

        return response()->json([
            'erreur' => 'Vous ne pouvez gérer que votre propre marché.',
            'code' => 'acces_marche_refuse',
        ], 403);
    }
}
