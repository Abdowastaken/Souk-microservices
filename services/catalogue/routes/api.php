<?php

use App\Http\Controllers\CataloguePublicController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\OffreController;
use App\Http\Controllers\ProduitController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\StatistiquesController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API catalogue — base catalogue_db
|--------------------------------------------------------------------------
|
| La gateway Nginx expose ce routeur sous le préfixe /api/catalogue.
|
| - produits : admin / responsable ;
| - offres   : fournisseur validé (publication, mise à jour, masquage, retrait) ;
| - listing des offres : public, filtré par le marché du JWT éventuel ;
| - catalogue public : sans compte, limité à 60 requêtes / minute / IP ;
| - statistiques : admin / responsable (tout), fournisseur (ses offres) ;
| - réservations : routes internes protégées par SERVICE_TOKEN (commandes).
|
*/

Route::prefix('catalogue')->group(function () {
    Route::get('health', HealthController::class)->name('catalogue.health');

    // Catalogue public : visiteurs et clients, sans jeton.
    Route::prefix('public')->middleware('throttle:60,1')->group(function () {
        Route::get('produits', [CataloguePublicController::class, 'index'])->name('public.produits.index');
        Route::get('produits/{produit}', [CataloguePublicController::class, 'show'])->name('public.produits.show');
    });

    Route::get('statistiques', [StatistiquesController::class, 'index'])
        ->middleware(['jwt', 'role:admin,responsable,fournisseur'])
        ->name('catalogue.statistiques');

    // Référentiel produits.
    Route::get('produits', [ProduitController::class, 'index'])
        ->middleware('jwt')
        ->name('produits.index');

    Route::middleware(['jwt', 'role:admin,responsable'])->group(function () {
        Route::post('produits', [ProduitController::class, 'store'])->name('produits.store');
        Route::put('produits/{produit}', [ProduitController::class, 'update'])->name('produits.update');
        Route::delete('produits/{produit}', [ProduitController::class, 'destroy'])->name('produits.destroy');
    });

    // Listing public / marchand : les fournisseurs bloqués sont exclus.
    Route::get('offres', [OffreController::class, 'index'])
        ->middleware('jwt_optionnel')
        ->name('offres.index');

    // Espace fournisseur.
    Route::middleware(['jwt', 'role:fournisseur'])->group(function () {
        Route::get('offres/miennes', [OffreController::class, 'miennes'])->name('offres.miennes');
        Route::post('offres', [OffreController::class, 'store'])->name('offres.store');
        Route::put('offres/{offre}', [OffreController::class, 'update'])->name('offres.update');
        Route::post('offres/{offre}/masquer', [OffreController::class, 'masquer'])->name('offres.masquer');
        Route::post('offres/{offre}/publier', [OffreController::class, 'publier'])->name('offres.publier');
        Route::post('offres/{offre}/retirer', [OffreController::class, 'retirer'])->name('offres.retirer');
    });

    // Réservations inter-services (commandes), jamais publiques.
    Route::middleware('service')->group(function () {
        Route::post('reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::post('reservations/{commandeId}/liberer', [ReservationController::class, 'liberer'])
            ->name('reservations.liberer');
        Route::get('reservations/{commandeId}', [ReservationController::class, 'index'])
            ->name('reservations.index');
    });
});
