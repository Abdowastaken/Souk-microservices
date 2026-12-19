<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\LivraisonController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API livraison — base livraison_db
|--------------------------------------------------------------------------
|
| La gateway Nginx expose ce routeur sous le préfixe /api/livraison.
|
| Rôles :
|  - livreur : consulte les missions disponibles, accepte une mission, la
|    démarre, la clôture (livrée) ou signale un échec ;
|  - client : suit la livraison de sa commande (lecture seule) ;
|  - admin : lecture globale et création manuelle ;
|  - commandes : création serveur à serveur via POST /interne/livraisons.
|
| Les routes statiques (/disponibles, /commande/{commande_id}) sont
| déclarées avant /{livraison}.
|
*/

Route::prefix('livraison')->group(function () {
    Route::get('health', HealthController::class)->name('livraison.health');

    Route::middleware('jwt')->group(function () {
        // Lecture des missions : un livreur ne voit que les siennes, l'admin toutes.
        Route::middleware('role:livreur,admin')->group(function () {
            Route::get('livraisons', [LivraisonController::class, 'index'])
                ->name('livraisons.index');

            Route::get('livraisons/disponibles', [LivraisonController::class, 'disponibles'])
                ->name('livraisons.disponibles');
        });

        // Création manuelle réservée à l'administrateur.
        Route::post('livraisons', [LivraisonController::class, 'store'])
            ->middleware('role:admin')
            ->name('livraisons.store');

        // Suivi client / livreur / admin (routes statiques avant {livraison}).
        Route::get('livraisons/commande/{commande_id}', [LivraisonController::class, 'parCommande'])
            ->middleware('role:client,livreur,admin')
            ->name('livraisons.par-commande');

        Route::get('livraisons/{livraison}', [LivraisonController::class, 'show'])
            ->middleware('role:client,livreur,admin')
            ->name('livraisons.show');

        // Tunnel logistique du livreur.
        Route::middleware('role:livreur')->group(function () {
            Route::post('livraisons/{livraison}/accepter', [LivraisonController::class, 'accepter'])
                ->name('livraisons.accepter');
            Route::post('livraisons/{livraison}/demarrer', [LivraisonController::class, 'demarrer'])
                ->name('livraisons.demarrer');
            Route::post('livraisons/{livraison}/livrer', [LivraisonController::class, 'livrer'])
                ->name('livraisons.livrer');
            Route::post('livraisons/{livraison}/echec', [LivraisonController::class, 'signalerEchec'])
                ->name('livraisons.echec');
        });
    });
});
