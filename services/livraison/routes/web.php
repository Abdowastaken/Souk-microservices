<?php

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'service' => config('souk.service'),
        'base_de_donnees' => config('souk.base_de_donnees'),
        'prefixe_api' => config('souk.prefixe_api'),
        'documentation' => 'Voir AGENTS.md à la racine du dépôt.',
    ]);
});

Route::get('/health', HealthController::class)->name('health');
