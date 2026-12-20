<?php

namespace App\Providers;

use App\Support\UtilisateurConnecte;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Les événements métier ne passent plus par des listeners : ils sont
        // écrits dans l'outbox (App\Messaging\Outbox) dans la transaction du
        // changement d'état, puis publiés par livraison:ticker.

        // Position GPS : 12 envois par minute et par livreur (un toutes les
        // 10 s côté frontend), quelle que soit l'adresse IP.
        RateLimiter::for('position-livreur', function (Request $request) {
            return Limit::perMinute(12)->by('livreur:'.(UtilisateurConnecte::id($request) ?: $request->ip()))
                ->response(fn () => response()->json([
                    'erreur' => 'Trop de positions envoyées : patientez quelques secondes.',
                    'code' => 'trop_de_requetes',
                ], 429));
        });
    }
}
