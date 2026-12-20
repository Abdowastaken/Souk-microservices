<?php

use App\Http\Controllers\InterneMarcheController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes internes (appels serveur à serveur)
|--------------------------------------------------------------------------
|
| Accessibles uniquement en direct sur http://marche:8000/interne/...
| Elles ne sont pas routées par la gateway Nginx et exigent X-Service-Token.
| La consultation des règles reste sur /api/marche/marches/{id}/regles.
|
*/

Route::middleware('service')->group(function () {
    // livraison et commandes : nom, adresse, ville et coordonnées d'un marché.
    Route::get('marches/{marche}', [InterneMarcheController::class, 'montrer'])
        ->whereNumber('marche')
        ->name('interne.marches.montrer');
});
