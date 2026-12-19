<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * Sonde de vie du service. Aucune I/O : la réponse ne dépend ni de MySQL ni de
 * RabbitMQ, afin que Docker puisse distinguer un service "mort" d'une
 * dépendance momentanément indisponible.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'service' => config('souk.service'),
            'base_de_donnees' => config('souk.base_de_donnees'),
            'prefixe_api' => config('souk.prefixe_api'),
            'statut' => 'ok',
            'horodatage' => now()->toIso8601String(),
        ]);
    }
}
