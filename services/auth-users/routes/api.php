<?php

use App\Http\Controllers\AdminFournisseurController;
use App\Http\Controllers\AdminStatistiquesController;
use App\Http\Controllers\AdminUtilisateurController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LivreurValidationController;
use App\Http\Controllers\MotDePasseController;
use App\Http\Controllers\ProfilClientController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API auth-users — base utilisateurs_db
|--------------------------------------------------------------------------
|
| La gateway Nginx expose ce routeur sous le préfixe /api/auth.
|
| Authentification : JWT stateless (php-open-source-saver/jwt-auth), claims
| sub / role / marche_id / statut. Toutes les routes métier exigent un jeton,
| sauf l'inscription, la connexion et la réinitialisation de mot de passe.
|
*/

Route::prefix('auth')->group(function () {
    Route::get('health', HealthController::class)->name('auth.health');

    // Public : création de compte, connexion, mot de passe oublié.
    Route::post('inscription', [AuthController::class, 'inscription'])->name('auth.inscription');
    Route::post('connexion', [AuthController::class, 'connexion'])->name('auth.connexion');
    Route::post('mot-de-passe/oubli', [MotDePasseController::class, 'oublier'])->name('auth.mot_de_passe.oubli');
    Route::post('mot-de-passe/reinitialiser', [MotDePasseController::class, 'reinitialiser'])
        ->name('auth.mot_de_passe.reinitialiser');

    // Authentifié.
    Route::middleware('jwt')->group(function () {
        Route::get('moi', [AuthController::class, 'moi'])->name('auth.moi');
        Route::post('deconnexion', [AuthController::class, 'deconnexion'])->name('auth.deconnexion');
    });

    // Espace du client : coordonnées, profil d'analyse, mot de passe, consentement.
    Route::middleware(['jwt', 'role:client'])->prefix('moi')->group(function () {
        Route::put('profil', [ProfilClientController::class, 'modifier'])->name('auth.moi.profil');
        Route::post('mot-de-passe', [ProfilClientController::class, 'changerMotDePasse'])->name('auth.moi.mot_de_passe');
        Route::put('consentement', [ProfilClientController::class, 'consentement'])->name('auth.moi.consentement');
    });

    // Validation des livreurs : un admin traite tous les marchés, un
    // responsable uniquement le sien (voir LivreurValidationController).
    Route::middleware(['jwt', 'role:admin,responsable'])->group(function () {
        Route::get('livreurs', [LivreurValidationController::class, 'index'])->name('livreurs.index');
        Route::post('livreurs/{livreur}/valider', [LivreurValidationController::class, 'valider'])
            ->name('livreurs.valider');
        Route::post('livreurs/{livreur}/refuser', [LivreurValidationController::class, 'refuser'])
            ->name('livreurs.refuser');
    });

    // Administration.
    Route::middleware(['jwt', 'role:admin'])->prefix('admin')->group(function () {
        Route::get('fournisseurs', [AdminFournisseurController::class, 'index'])->name('admin.fournisseurs.index');
        Route::post('fournisseurs/{fournisseur}/valider', [AdminFournisseurController::class, 'valider'])
            ->name('admin.fournisseurs.valider');
        Route::post('fournisseurs/{fournisseur}/refuser', [AdminFournisseurController::class, 'refuser'])
            ->name('admin.fournisseurs.refuser');

        Route::get('statistiques', [AdminStatistiquesController::class, 'index'])->name('admin.statistiques');

        Route::get('utilisateurs', [AdminUtilisateurController::class, 'index'])->name('admin.utilisateurs.index');
        Route::post('utilisateurs/{utilisateur}/suspendre', [AdminUtilisateurController::class, 'suspendre'])
            ->name('admin.utilisateurs.suspendre');
        Route::post('utilisateurs/{utilisateur}/reactiver', [AdminUtilisateurController::class, 'reactiver'])
            ->name('admin.utilisateurs.reactiver');

        Route::post('responsables', [AdminUtilisateurController::class, 'creerResponsable'])
            ->name('admin.responsables.creer');
    });
});
