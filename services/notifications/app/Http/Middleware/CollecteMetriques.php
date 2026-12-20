<?php

namespace App\Http\Middleware;

use App\Support\Metriques;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compte chaque requête HTTP et mesure sa durée. Le libellé `route` utilise le
 * motif de la route (ex. /api/commandes/{commande}) et non l'URL brute, afin
 * de garder un nombre de séries Prometheus borné.
 */
class CollecteMetriques
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->exclue($request)) {
            return $next($request);
        }

        $debut = microtime(true);
        $statut = 500;

        try {
            $response = $next($request);
            $statut = $response->getStatusCode();

            return $response;
        } finally {
            $route = $request->route()?->uri();

            if ($route === null) {
                $route = preg_replace('/\d+/', '{id}', trim($request->path(), '/')) ?? 'inconnue';
            }

            $etiquettes = [
                'method' => $request->method(),
                'route' => '/'.ltrim((string) $route, '/'),
                'status' => (string) $statut,
            ];

            Metriques::incrementer('souk_http_requests_total', $etiquettes);
            Metriques::observerDuree(
                'souk_http_request_duration_seconds',
                $etiquettes,
                microtime(true) - $debut,
            );
        }
    }

    /**
     * Les sondes Docker et le scrape lui-même ne doivent pas fausser les
     * statistiques métier.
     */
    private function exclue(Request $request): bool
    {
        return $request->is('metrics', 'up', 'health', 'api/*/health');
    }
}
