<?php

use App\Http\Controllers\InterneOffreController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes internes (appels serveur à serveur)
|--------------------------------------------------------------------------
|
| Montées sous /interne, protégées par X-Service-Token, jamais exposées par la
| gateway. commandes y lit les offres pour figer produit_nom et prix_kg avant
| de créer une commande. Les réservations restent sous
| /api/catalogue/reservations (mêmes jetons de service).
|
*/

Route::middleware('service')->group(function () {
    Route::post('offres/lot', [InterneOffreController::class, 'lot'])->name('interne.offres.lot');
    Route::get('offres/{offre}', [InterneOffreController::class, 'montrer'])->name('interne.offres.montrer');
});
