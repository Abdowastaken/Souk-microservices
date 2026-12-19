<?php

use App\Http\Controllers\ClientCommandeController;
use App\Http\Controllers\CommandeController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\PanierController;
use App\Http\Controllers\ReclamationController;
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
|  - client : gère son panier, le valide (une commande par fournisseur),
|    consulte son historique et annule avant acceptation ;
|  - fournisseur : accepte/refuse, fait avancer la commande, répond aux
|    réclamations, approuve une annulation après acceptation ;
|  - responsable : arbitre les réclamations et suspend un fournisseur sur
|    son marché, à partir des strikes actifs ;
|  - admin : lecture globale et arbitrage.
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

        // Client : panier et historique (routes statiques avant {commande}).
        Route::middleware('role:client')->prefix('panier')->group(function () {
            Route::get('/', [PanierController::class, 'show'])->name('panier.show');
            Route::delete('/', [PanierController::class, 'vider'])->name('panier.vider');
            Route::post('lignes', [PanierController::class, 'ajouter'])->name('panier.ajouter');
            Route::put('lignes/{offre}', [PanierController::class, 'modifier'])->whereNumber('offre')->name('panier.modifier');
            Route::delete('lignes/{offre}', [PanierController::class, 'retirer'])->whereNumber('offre')->name('panier.retirer');
            Route::post('valider', [PanierController::class, 'valider'])->name('panier.valider');
        });

        Route::get('mes-commandes', [ClientCommandeController::class, 'index'])
            ->middleware('role:client')
            ->name('commandes.client.index');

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
            ->middleware('role:marchand,fournisseur,client')
            ->name('commandes.annuler');
    });
});
