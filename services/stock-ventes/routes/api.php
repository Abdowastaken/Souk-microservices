<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\InterneReservationClientController;
use App\Http\Controllers\StatistiquesController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockPublicController;
use App\Http\Controllers\VenteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API stock-ventes — base stock_ventes_db
|--------------------------------------------------------------------------
|
| La gateway Nginx expose ce routeur sous le préfixe /api/stock.
|
| Les routes métier sont réservées au marchand et portent sur ses propres
| stocks/ventes. L'alimentation du stock par commande.receptionnee arrive
| par RabbitMQ (aucune route publique pour cela).
|
| SOUK-36 :
|  - public : produits en stock chez les marchands, sans compte (throttle) ;
|  - interne : réservations des commandes client, jeton de service
|    (même pattern que les réservations du catalogue).
|
*/

Route::prefix('stock')->group(function () {
    Route::get('health', HealthController::class)->name('stock.health');

    // Catalogue de détail : visiteurs et clients, sans jeton.
    Route::prefix('public')->middleware('throttle:60,1')->group(function () {
        Route::get('produits', [StockPublicController::class, 'index'])->name('stock.public.produits.index');
        Route::get('produits/{produit}', [StockPublicController::class, 'show'])
            ->whereNumber('produit')
            ->name('stock.public.produits.show');
    });

    // Commandes client (appels de commandes), jamais publics.
    Route::prefix('interne')->middleware('service')->group(function () {
        Route::post('stocks/lot', [InterneReservationClientController::class, 'stocks'])->name('stock.interne.stocks.lot');
        Route::post('reservations-client', [InterneReservationClientController::class, 'reserver'])
            ->name('stock.interne.reservations_client.store');
        Route::post('reservations-client/{commande}/liberer', [InterneReservationClientController::class, 'liberer'])
            ->whereNumber('commande')
            ->name('stock.interne.reservations_client.liberer');
        Route::post('reservations-client/{commande}/perte', [InterneReservationClientController::class, 'perte'])
            ->whereNumber('commande')
            ->name('stock.interne.reservations_client.perte');
    });

    Route::middleware(['jwt', 'role:marchand'])->group(function () {
        Route::get('statistiques', [StatistiquesController::class, 'index'])->name('stock.statistiques');

        Route::get('stocks', [StockController::class, 'index'])->name('stocks.index');
        Route::get('stocks/alertes', [StockController::class, 'alertes'])->name('stocks.alertes');
        Route::put('stocks/{stock}', [StockController::class, 'update'])->name('stocks.update');
        Route::post('stocks/{stock}/mouvements', [StockController::class, 'mouvement'])->name('stocks.mouvements.store');

        Route::get('ventes', [VenteController::class, 'index'])->name('ventes.index');
        Route::post('ventes', [VenteController::class, 'store'])->name('ventes.store');
        Route::get('ventes/{vente}', [VenteController::class, 'show'])->name('ventes.show');
        Route::post('ventes/{vente}/confirmer', [VenteController::class, 'confirmer'])->name('ventes.confirmer');
        Route::post('ventes/{vente}/annuler', [VenteController::class, 'annuler'])->name('ventes.annuler');
    });
});
