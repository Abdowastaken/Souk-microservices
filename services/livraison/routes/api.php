<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\LivraisonController;
use App\Http\Controllers\LivreurController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API livraison — base livraison_db
|--------------------------------------------------------------------------
|
| La gateway Nginx expose ce routeur sous le préfixe /api/livraison.
|
| Rôles :
|  - livreur VALIDÉ (middleware livreur_valide, auth-users, cache 60 s) :
|    disponibilité, position GPS, offre en cours (une à la fois), accepter ou
|    refuser, course en cours, « Récupérée » (demarrer), livrer, échec,
|    annulation pour client injoignable ;
|  - client : suit la livraison de sa commande (jamais la position du livreur) ;
|  - marchand : suit les livraisons de ses commandes, relance une recherche
|    restée sans livreur ;
|  - admin : lecture globale, file d'attente, création manuelle ;
|  - commandes : création serveur à serveur via POST /interne/livraisons et
|    l'événement commande.prete_a_livrer.
|
| Les routes statiques (/disponibles, /commande/{commande_id}) sont
| déclarées avant /{livraison}.
|
*/

Route::prefix('livraison')->group(function () {
    Route::get('health', HealthController::class)->name('livraison.health');

    Route::middleware('jwt')->group(function () {
        // Espace du livreur validé.
        Route::prefix('livreur')->middleware(['role:livreur', 'livreur_valide'])->group(function () {
            Route::get('disponibilite', [LivreurController::class, 'disponibilite'])->name('livreur.disponibilite');
            Route::put('disponibilite', [LivreurController::class, 'changerDisponibilite'])->name('livreur.disponibilite.changer');
            Route::put('position', [LivreurController::class, 'position'])
                ->middleware('throttle:position-livreur')
                ->name('livreur.position');
            Route::get('offre-en-cours', [LivreurController::class, 'offreEnCours'])->name('livreur.offre');
            Route::post('offres/{offre}/accepter', [LivreurController::class, 'accepter'])
                ->whereNumber('offre')->name('livreur.offres.accepter');
            Route::post('offres/{offre}/refuser', [LivreurController::class, 'refuser'])
                ->whereNumber('offre')->name('livreur.offres.refuser');
            Route::get('course-en-cours', [LivreurController::class, 'courseEnCours'])->name('livreur.course');
        });

        // Historique : un livreur ne voit que ses courses, l'admin toutes.
        Route::get('livraisons', [LivraisonController::class, 'index'])
            ->middleware(['role:livreur,admin', 'livreur_valide'])
            ->name('livraisons.index');

        // File d'attente des missions sans livreur : admin uniquement.
        Route::get('livraisons/disponibles', [LivraisonController::class, 'disponibles'])
            ->middleware('role:admin')
            ->name('livraisons.disponibles');

        // Création manuelle réservée à l'administrateur.
        Route::post('livraisons', [LivraisonController::class, 'store'])
            ->middleware('role:admin')
            ->name('livraisons.store');

        // Relance de la recherche par le marchand propriétaire.
        Route::post('livraisons/commande/{commande_id}/relancer', [LivraisonController::class, 'relancer'])
            ->middleware('role:marchand')
            ->whereNumber('commande_id')
            ->name('livraisons.relancer');

        // Suivi (routes statiques avant {livraison}).
        Route::get('livraisons/commande/{commande_id}', [LivraisonController::class, 'parCommande'])
            ->middleware(['role:client,livreur,marchand,admin', 'livreur_valide'])
            ->name('livraisons.par-commande');

        Route::get('livraisons/{livraison}', [LivraisonController::class, 'show'])
            ->middleware(['role:client,livreur,marchand,admin', 'livreur_valide'])
            ->name('livraisons.show');

        // Course du livreur assigné.
        Route::middleware(['role:livreur', 'livreur_valide'])->group(function () {
            Route::post('livraisons/{livraison}/demarrer', [LivraisonController::class, 'demarrer'])
                ->name('livraisons.demarrer');
            Route::post('livraisons/{livraison}/livrer', [LivraisonController::class, 'livrer'])
                ->name('livraisons.livrer');
            Route::post('livraisons/{livraison}/echec', [LivraisonController::class, 'signalerEchec'])
                ->name('livraisons.echec');
            Route::post('livraisons/{livraison}/annuler-client-absent', [LivraisonController::class, 'annulerClientAbsent'])
                ->name('livraisons.annuler-client-absent');
        });
    });
});
