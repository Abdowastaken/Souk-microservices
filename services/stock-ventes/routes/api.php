<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\StatistiquesController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\VenteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API stock-ventes — base stock_ventes_db
|--------------------------------------------------------------------------
|
| La gateway Nginx expose ce routeur sous le préfixe /api/stock.
|
| Toutes les routes métier sont réservées au marchand et portent sur ses
| propres stocks/ventes. L'alimentation du stock par commande.receptionnee
| arrive par RabbitMQ (aucune route publique pour cela).
|
*/

Route::prefix('stock')->group(function () {
    Route::get('health', HealthController::class)->name('stock.health');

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
