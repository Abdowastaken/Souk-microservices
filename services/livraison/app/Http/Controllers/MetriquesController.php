<?php

namespace App\Http\Controllers;

use App\Support\Metriques;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Exposition Prometheus au format texte 0.0.4. La route est interne
 * (/metrics) : elle n'est jamais exposée par la gateway publique.
 */
class MetriquesController extends Controller
{
    public function __invoke(): Response
    {
        $service = (string) config('souk.service');
        $base = (string) config('souk.base_de_donnees');
        $prefixe = (string) config('souk.prefixe_api');

        $baseJoignable = 0;

        try {
            DB::select('SELECT 1');
            $baseJoignable = 1;
        } catch (Throwable) {
            $baseJoignable = 0;
        }

        $corps = Metriques::exposer()
            ."# HELP souk_service_info Identite du microservice.\n"
            ."# TYPE souk_service_info gauge\n"
            .sprintf(
                'souk_service_info{service="%s",database="%s",prefixe_api="%s"} 1'."\n",
                $service,
                $base,
                $prefixe,
            )
            ."# HELP souk_database_up Indique si la base du service repond (SELECT 1).\n"
            ."# TYPE souk_database_up gauge\n"
            .sprintf('souk_database_up{database="%s"} %d'."\n", $base, $baseJoignable)
            ."# HELP souk_php_memory_usage_bytes Memoire allouee par PHP pour cette requete.\n"
            ."# TYPE souk_php_memory_usage_bytes gauge\n"
            .sprintf('souk_php_memory_usage_bytes %d'."\n", memory_get_usage(true));

        return response($corps, 200, [
            'Content-Type' => 'text/plain; version=0.0.4; charset=utf-8',
        ]);
    }
}
