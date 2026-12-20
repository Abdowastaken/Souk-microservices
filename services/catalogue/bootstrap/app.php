<?php

use App\Exceptions\ConflitMetier;
use App\Exceptions\ServiceIndisponible;
use App\Http\Controllers\MetriquesController;
use App\Http\Middleware\CollecteMetriques;
use App\Http\Middleware\ExigeRole;
use App\Http\Middleware\VerifieJetonJwt;
use App\Http\Middleware\VerifieJetonJwtOptionnel;
use App\Http\Middleware\VerifieJetonService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Métriques Prometheus : http://<service>:8000/metrics (scrape interne).
            Route::get('metrics', MetriquesController::class)->name('metrics');

            // Routes serveur à serveur : http://<service>:8000/interne/...
            // Elles ne passent jamais par la gateway publique.
            Route::middleware('api')
                ->prefix('interne')
                ->group(base_path('routes/interne.php'));
        },
    )
    ->withEvents(discover: false)
    ->withMiddleware(function (Middleware $middleware) {
        // La gateway Nginx termine la connexion et transmet l'IP réelle du client.
        $middleware->trustProxies(at: '*');

        // Compteurs et durées HTTP pour /metrics.
        $middleware->append(CollecteMetriques::class);

        $middleware->alias([
            'jwt' => VerifieJetonJwt::class,
            'jwt_optionnel' => VerifieJetonJwtOptionnel::class,
            'role' => ExigeRole::class,
            'service' => VerifieJetonService::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Les conflits métier sont des réponses attendues (409/422), pas des bugs :
        // inutile de les journaliser avec une pile d'appels.
        $exceptions->dontReport([
            ConflitMetier::class,
        ]);

        // Toutes les erreurs sortent au format {"erreur": "...", "code": "..."}.
        $exceptions->render(function (ValidationException $e) {
            return response()->json([
                'erreur' => 'Données invalides.',
                'code' => 'validation',
                'details' => $e->errors(),
            ], 422);
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e) {
            return response()->json([
                'erreur' => 'Ressource introuvable.',
                'code' => 'ressource_introuvable',
            ], 404);
        });

        $exceptions->render(function (AuthenticationException $e) {
            return response()->json([
                'erreur' => 'Authentification requise.',
                'code' => 'non_authentifie',
            ], 401);
        });

        $exceptions->render(function (QueryException $e) {
            // Seules les violations d'intégrité deviennent un 409 explicite ;
            // une base injoignable reste une erreur serveur (500).
            if (str_starts_with((string) $e->getCode(), '23')) {
                return response()->json([
                    'erreur' => 'Opération refusée : contrainte de données violée.',
                    'code' => 'conflit_donnees',
                ], 409);
            }

            return null;
        });

        $exceptions->render(function (ConflitMetier $e) {
            return response()->json([
                'erreur' => $e->getMessage(),
                'code' => $e->codeErreur,
            ], $e->statut);
        });

        $exceptions->render(function (ServiceIndisponible $e) {
            return response()->json([
                'erreur' => $e->getMessage(),
                'code' => 'service_indisponible',
            ], 503);
        });

        // Limitation de débit (catalogue public) : déclaré avant HttpExceptionInterface,
        // dont ThrottleRequestsException hérite. Retry-After est conservé.
        $exceptions->render(function (ThrottleRequestsException $e) {
            return response()->json([
                'erreur' => 'Trop de requêtes : réessayez dans quelques instants.',
                'code' => 'trop_de_requetes',
            ], 429, $e->getHeaders());
        });

        $exceptions->render(function (HttpExceptionInterface $e) {
            return response()->json([
                'erreur' => $e->getMessage() !== '' ? $e->getMessage() : 'Requête refusée.',
                'code' => 'requete_refusee',
            ], $e->getStatusCode());
        });
    })->create();
