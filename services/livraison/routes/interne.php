<?php

use App\Http\Controllers\InterneLivraisonController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes internes (appels serveur à serveur)
|--------------------------------------------------------------------------
|
| Accessibles uniquement en direct sur http://livraison:8000/interne/...
| Elles ne sont pas routées par la gateway Nginx et exigent X-Service-Token.
|
*/

Route::middleware('service')->group(function () {
    Route::post('livraisons', [InterneLivraisonController::class, 'store'])
        ->name('interne.livraisons.store');
});
