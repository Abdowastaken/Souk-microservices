<?php

use App\Http\Controllers\AbonnementController;
use App\Http\Controllers\BoutiqueController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LoyerController;
use App\Http\Controllers\MarcheController;
use App\Http\Controllers\ReglesController;
use App\Http\Controllers\StatistiquesController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API marche — base marche_db
|--------------------------------------------------------------------------
|
| La gateway Nginx expose ce routeur sous le préfixe /api/marche.
| Un responsable n'agit que sur son marché (claim JWT marche_id) ; un admin
| sur tous. La lecture des règles accepte aussi le jeton de service, pour que
| commandes puisse les récupérer sans passer par un compte utilisateur.
|
*/

Route::prefix('marche')->group(function () {
    Route::get('health', HealthController::class)->name('marche.health');

    // Public : marchés actifs (id, nom, ville) pour le choix du marché à
    // l'inscription d'un marchand. Déclarée avant marches/{marche}.
    Route::get('marches/publics', [MarcheController::class, 'publics'])->name('marches.publics');

    // Règles d'un marché : lecture interne ou utilisateur authentifié.
    Route::get('marches/{marche}/regles', [ReglesController::class, 'montrer'])
        ->middleware('service_ou_jwt')
        ->name('marche.regles.montrer');

    // Loyers du marchand connecté (ses propres boutiques).
    Route::get('loyers/miens', [LoyerController::class, 'miens'])
        ->middleware(['jwt', 'role:marchand'])
        ->name('loyers.miens');

    Route::middleware(['jwt', 'role:admin,responsable'])->group(function () {
        Route::get('marches', [MarcheController::class, 'index'])->name('marches.index');
        Route::get('marches/{marche}', [MarcheController::class, 'show'])->name('marches.show');
        Route::get('marches/{marche}/statistiques', [StatistiquesController::class, 'index'])->name('marches.statistiques');

        Route::put('marches/{marche}/regles', [ReglesController::class, 'modifier'])->name('marche.regles.modifier');

        Route::get('marches/{marche}/boutiques', [BoutiqueController::class, 'index'])->name('boutiques.index');
        Route::post('marches/{marche}/boutiques', [BoutiqueController::class, 'store'])->name('boutiques.store');
        Route::put('boutiques/{boutique}', [BoutiqueController::class, 'update'])->name('boutiques.update');

        Route::get('marches/{marche}/loyers', [LoyerController::class, 'index'])->name('loyers.index');
        Route::post('marches/{marche}/loyers/generer', [LoyerController::class, 'generer'])->name('loyers.generer');
        Route::put('loyers/{loyer}', [LoyerController::class, 'paiement'])->name('loyers.paiement');
    });

    Route::middleware(['jwt', 'role:admin'])->group(function () {
        Route::post('marches', [MarcheController::class, 'store'])->name('marches.store');
        Route::put('marches/{marche}', [MarcheController::class, 'update'])->name('marches.update');

        Route::get('marches/{marche}/abonnements', [AbonnementController::class, 'index'])->name('abonnements.index');
        Route::post('marches/{marche}/abonnements', [AbonnementController::class, 'store'])->name('abonnements.store');
        Route::put('abonnements/{abonnement}', [AbonnementController::class, 'update'])->name('abonnements.update');
    });
});
