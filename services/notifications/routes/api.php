<?php

use App\Http\Controllers\AutorisationCanalController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API notifications — base notifications_db
|--------------------------------------------------------------------------
|
| La gateway Nginx expose ce routeur sous le préfixe /api/notifications ;
| le serveur WebSocket Reverb (conteneur notifications-reverb) est exposé
| sous /ws/.
|
| Tout utilisateur connecté (jwt) lit et marque SES notifications.
| L'abonnement temps réel (broadcasting/auth) est réservé aux rôles qui ont
| un canal privé : client, livreur, marchand.
|
*/

Route::prefix('notifications')->group(function () {
    Route::get('health', HealthController::class)->name('notifications.health');

    Route::middleware('jwt')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('non-lues/compte', [NotificationController::class, 'compteNonLues'])->name('notifications.compte');
        Route::post('lues', [NotificationController::class, 'marquerToutesLues'])->name('notifications.toutes_lues');
        Route::post('{notification}/lue', [NotificationController::class, 'marquerLue'])
            ->whereNumber('notification')
            ->name('notifications.lue');

        Route::post('broadcasting/auth', AutorisationCanalController::class)
            ->middleware(['role:client,livreur,marchand', 'throttle:60,1'])
            ->name('notifications.broadcasting_auth');
    });
});
