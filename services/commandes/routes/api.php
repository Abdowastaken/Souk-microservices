<?php

use App\Http\Controllers\CommandeClientController;
use App\Http\Controllers\CommandeController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\PanierClientController;
use App\Http\Controllers\ReclamationController;
use App\Http\Controllers\StatistiquesController;
use App\Http\Controllers\StrikeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API commandes — base commandes_db
|--------------------------------------------------------------------------
|
| La gateway Nginx expose ce routeur sous le préfixe /api/commandes.
|
| Rôles :
|  - marchand : crée une commande, réceptionne, paie, demande l'annulation ;
|  - fournisseur : accepte/refuse, fait avancer la commande, répond aux
|    réclamations, approuve une annulation après acceptation ;
|  - responsable : arbitre les réclamations et suspend un fournisseur sur
|    son marché, à partir des strikes actifs ;
|  - admin : lecture globale et arbitrage.
|
| Commandes client (SOUK-36, préfixe commandes/client, table commandes_client) :
|  - client : panier sur le stock des marchands d'UN marché, validation
|    (une commande par marchand), suivi, annulation
|    tant que la commande est en attente ;
|  - marchand : commandes reçues, transitions, décision de stock ;
|  - responsable (son marché) et admin : lecture seule.
|
*/

Route::prefix('commandes')->group(function () {
    Route::get('health', HealthController::class)->name('commandes.health');

    Route::middleware('jwt')->group(function () {
        // Marchand : création.
        Route::post('/', [CommandeController::class, 'store'])
            ->middleware('role:marchand')
            ->name('commandes.store');

        // Lecture selon le rôle (marchand / fournisseur / responsable / admin).
        Route::get('/', [CommandeController::class, 'index'])->name('commandes.index');

        // ---- Commandes client (routes statiques avant {commande}) ----------
        Route::prefix('client')->group(function () {
            Route::middleware('role:client')->group(function () {
                Route::get('panier', [PanierClientController::class, 'show'])->name('client.panier.show');
                Route::delete('panier', [PanierClientController::class, 'vider'])->name('client.panier.vider');
                Route::post('panier/lignes', [PanierClientController::class, 'ajouter'])->name('client.panier.lignes.store');
                Route::put('panier/lignes/{stock}', [PanierClientController::class, 'modifier'])
                    ->whereNumber('stock')->name('client.panier.lignes.update');
                Route::delete('panier/lignes/{stock}', [PanierClientController::class, 'retirer'])
                    ->whereNumber('stock')->name('client.panier.lignes.destroy');
                Route::post('panier/valider', [PanierClientController::class, 'valider'])
                    ->middleware('throttle:10,1')->name('client.panier.valider');
            });

            Route::get('recues', [CommandeClientController::class, 'recues'])
                ->middleware('role:marchand')->name('client.commandes.recues');

            Route::get('/', [CommandeClientController::class, 'index'])
                ->middleware('role:client,admin,responsable')->name('client.commandes.index');

            Route::get('{commande}', [CommandeClientController::class, 'show'])
                ->middleware('role:client,marchand,admin,responsable')->whereNumber('commande')->name('client.commandes.show');

            // Client (en attente) ou marchand (motif obligatoire, jusqu'à prete_a_livrer).
            Route::post('{commande}/annuler', [CommandeClientController::class, 'annuler'])
                ->middleware('role:client,marchand')->whereNumber('commande')->name('client.commandes.annuler');

            Route::middleware('role:marchand')->whereNumber('commande')->group(function () {
                Route::post('{commande}/accepter', [CommandeClientController::class, 'accepter'])->name('client.commandes.accepter');
                Route::post('{commande}/refuser', [CommandeClientController::class, 'refuser'])->name('client.commandes.refuser');
                Route::post('{commande}/preparer', [CommandeClientController::class, 'preparer'])->name('client.commandes.preparer');
                Route::post('{commande}/prete', [CommandeClientController::class, 'prete'])->name('client.commandes.prete');
                Route::post('{commande}/retrait-effectue', [CommandeClientController::class, 'retraitEffectue'])
                    ->name('client.commandes.retrait');
                Route::post('{commande}/decision-stock', [CommandeClientController::class, 'decisionStock'])
                    ->name('client.commandes.decision_stock');
            });
        });

        // Statistiques, avec le périmètre de la liste (route statique avant {commande}).
        Route::get('statistiques', [StatistiquesController::class, 'index'])
            ->middleware('role:admin,responsable,fournisseur,marchand')
            ->name('commandes.statistiques');

        // Réclamations (routes statiques déclarées avant {commande}).
        Route::get('reclamations', [ReclamationController::class, 'index'])
            ->middleware('role:admin,responsable,fournisseur')
            ->name('reclamations.index');

        Route::post('reclamations/{reclamation}/repondre', [ReclamationController::class, 'repondre'])
            ->middleware('role:fournisseur')
            ->name('reclamations.repondre');

        Route::post('reclamations/{reclamation}/arbitrer', [ReclamationController::class, 'arbitrer'])
            ->middleware('role:admin,responsable')
            ->name('reclamations.arbitrer');

        // Strikes et suspensions (routes statiques avant {commande}).
        Route::get('fournisseurs/{fournisseur}/strikes', [StrikeController::class, 'index'])
            ->middleware('role:admin,responsable,fournisseur')
            ->name('strikes.index');

        Route::post('fournisseurs/{fournisseur}/suspendre', [StrikeController::class, 'suspendre'])
            ->middleware('role:admin,responsable')
            ->name('fournisseurs.suspendre');

        Route::get('{commande}', [CommandeController::class, 'show'])->name('commandes.show');

        // Fournisseur : acceptation, refus, tunnel logistique, annulation approuvée.
        Route::middleware('role:fournisseur')->group(function () {
            Route::post('{commande}/accepter', [CommandeController::class, 'accepter'])->name('commandes.accepter');
            Route::post('{commande}/refuser', [CommandeController::class, 'refuser'])->name('commandes.refuser');
            Route::post('{commande}/preparer', [CommandeController::class, 'preparer'])->name('commandes.preparer');
            Route::post('{commande}/expedier', [CommandeController::class, 'expedier'])->name('commandes.expedier');
            Route::post('{commande}/prete', [CommandeController::class, 'prete'])->name('commandes.prete');
            Route::post('{commande}/livrer', [CommandeController::class, 'livrer'])->name('commandes.livrer');
        });

        // Marchand : réception, paiements, annulation libre avant acceptation.
        Route::middleware('role:marchand')->group(function () {
            Route::post('{commande}/reception', [CommandeController::class, 'receptionner'])->name('commandes.receptionner');
            Route::post('{commande}/paiements', [CommandeController::class, 'enregistrerPaiement'])->name('commandes.paiements.store');
        });

        Route::get('{commande}/paiements', [CommandeController::class, 'paiements'])->name('commandes.paiements.index');

        // Marchand ou fournisseur : le service vérifie le statut et l'approbation.
        Route::post('{commande}/annuler', [CommandeController::class, 'annuler'])
            ->middleware('role:marchand,fournisseur')
            ->name('commandes.annuler');
    });
});
