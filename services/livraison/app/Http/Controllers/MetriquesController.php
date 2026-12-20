<?php

namespace App\Http\Controllers;

use App\Messaging\Outbox;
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
        $outboxEnAttente = -1;
        $outboxAge = 0;
        $offresEnCours = 0;
        $livreursDisponibles = 0;

        try {
            DB::select('SELECT 1');
            $baseJoignable = 1;
            $outboxEnAttente = Outbox::enAttente();
            $outboxAge = Outbox::ageDuPlusAncien();
            $offresEnCours = DB::table('offres_livraison')->where('statut', 'envoyee')->count();
            $livreursDisponibles = DB::table('livreurs_disponibilite')->where('disponible', true)->count();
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
            ."# HELP souk_outbox_evenements_en_attente Evenements de l'outbox pas encore publies sur RabbitMQ (-1 : base injoignable).\n"
            ."# TYPE souk_outbox_evenements_en_attente gauge\n"
            .sprintf('souk_outbox_evenements_en_attente{service="%s"} %d'."\n", $service, $outboxEnAttente)
            ."# HELP souk_outbox_plus_ancien_secondes Age du plus ancien evenement non publie.\n"
            ."# TYPE souk_outbox_plus_ancien_secondes gauge\n"
            .sprintf('souk_outbox_plus_ancien_secondes{service="%s"} %d'."\n", $service, $outboxAge)
            ."# HELP souk_livraison_offres_en_cours Offres envoyees a un livreur, en attente de reponse.\n"
            ."# TYPE souk_livraison_offres_en_cours gauge\n"
            .sprintf('souk_livraison_offres_en_cours %d'."\n", $offresEnCours)
            ."# HELP souk_livraison_livreurs_disponibles Livreurs ayant active leur disponibilite.\n"
            ."# TYPE souk_livraison_livreurs_disponibles gauge\n"
            .sprintf('souk_livraison_livreurs_disponibles %d'."\n", $livreursDisponibles)
            ."# HELP souk_php_memory_usage_bytes Memoire allouee par PHP pour cette requete.\n"
            ."# TYPE souk_php_memory_usage_bytes gauge\n"
            .sprintf('souk_php_memory_usage_bytes %d'."\n", memory_get_usage(true));

        return response($corps, 200, [
            'Content-Type' => 'text/plain; version=0.0.4; charset=utf-8',
        ]);
    }
}
