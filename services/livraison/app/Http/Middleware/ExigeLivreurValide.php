<?php

namespace App\Http\Middleware;

use App\Services\ClientsInternes;
use App\Support\UtilisateurConnecte;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Toute action d'un livreur exige un compte VALIDÉ (admin ou responsable de
 * son marché) et actif, lu sur auth-users (/interne/livreurs/{id}, cache 60 s
 * au plus). Les autres rôles passent sans contrôle. La fiche est exposée dans
 * la requête (attribut "livreur") pour éviter un second appel.
 */
class ExigeLivreurValide
{
    public function __construct(private readonly ClientsInternes $internes) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (UtilisateurConnecte::role($request) !== 'livreur') {
            return $next($request);
        }

        $fiche = $this->internes->livreur(UtilisateurConnecte::id($request));
        $statut = $fiche['statut_validation'] ?? null;

        if ($fiche === null || $statut !== 'valide' || ($fiche['statut'] ?? 'actif') !== 'actif') {
            return response()->json([
                'erreur' => match ($statut) {
                    'en_attente' => 'Votre compte livreur est en attente de validation.',
                    'refuse' => 'Votre compte livreur a ete refuse.',
                    default => 'Votre compte livreur n’est pas valide.',
                },
                'code' => 'livreur_non_valide',
                'statut_validation' => $statut,
            ], 403);
        }

        $request->attributes->set('livreur', $fiche);

        return $next($request);
    }
}
