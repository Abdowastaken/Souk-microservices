<?php

use App\Http\Controllers\InterneFournisseurController;
use App\Http\Controllers\InterneUtilisateurController;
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

    // commandes : copie nom et prénom du client (jamais CIN, email ni adresse).
    Route::get('clients/{id}', [InterneUtilisateurController::class, 'client'])
        ->whereNumber('id')
        ->name('interne.clients.montrer');

    // livraison : validation, marché et contact d'un livreur (jamais CIN ni email).
    Route::get('livreurs/{id}', [InterneUtilisateurController::class, 'livreur'])
        ->whereNumber('id')
        ->name('interne.livreurs.montrer');

    // stock-ventes : marché d'un marchand (rattachement des stocks existants).
    Route::get('marchands/{id}', [InterneUtilisateurController::class, 'marchand'])
        ->whereNumber('id')
        ->name('interne.marchands.montrer');
});
