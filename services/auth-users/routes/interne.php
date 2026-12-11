<?php

use App\Http\Controllers\InterneFournisseurController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes internes (appels serveur à serveur)
|--------------------------------------------------------------------------
|
| Accessibles uniquement en direct sur http://auth-users:8000/interne/...
| Elles ne sont pas routées par la gateway Nginx et exigent SERVICE_TOKEN.
|
| catalogue s'en sert pour vérifier le statut de validation d'un fournisseur
| avant de le laisser publier une offre.
|
*/

Route::middleware('service')->group(function () {
    Route::get('fournisseurs/par-utilisateur/{utilisateurId}', [InterneFournisseurController::class, 'parUtilisateur'])
        ->name('interne.fournisseurs.par_utilisateur');
    Route::get('fournisseurs/{fournisseur}', [InterneFournisseurController::class, 'montrer'])
        ->name('interne.fournisseurs.montrer');
});
