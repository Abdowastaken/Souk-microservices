<?php

namespace App\Console\Commands;

use App\Messaging\TraitementEvenements;
use Illuminate\Console\Command;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

/**
 * Consommateur RabbitMQ de commandes (repris de b70cf22, SOUK-36).
 * Événements du microservice livraison (livree, echouee, acceptee, demarree,
 * proche, sans_livreur, recherche_relancee), appliqués aux commandes client.
 *
 * Exchange topic durable "souk.events", queue durable dédiée avec
 * dead-letter exchange "souk.events.dlq". Le message n'est acquitté qu'après
 * la transaction d'écriture ; en cas d'échec il part en DLQ.
 */
class ConsommeEvenements extends Command
{
    protected $signature = 'rabbitmq:consommer {--queue= : Nom de la queue (défaut : souk.commandes.evenements)}';

    protected $description = 'Consomme les événements livraison.* qui font avancer les commandes client';

    private const ROUTING_KEYS = TraitementEvenements::TYPES_SUPPORTES;

    public function handle(TraitementEvenements $traitement): int
    {
        $config = config('rabbitmq');

        $queue = $this->option('queue') ?: $config['queue_prefix'].'.evenements';

        $this->info("Connexion à RabbitMQ {$config['host']}:{$config['port']} — queue {$queue}");
        $this->info('Exchange : '.$config['exchange'].' | DLX : '.$config['dead_letter_exchange']);

        $connexion = new AMQPStreamConnection(
            $config['host'],
            $config['port'],
            $config['user'],
            $config['password'],
            $config['vhost'],
            false,
            'AMQPLAIN',
            null,
            'en_US',
            5.0,
            0.0,
        );

        $canal = $connexion->channel();

        $canal->exchange_declare($config['exchange'], $config['exchange_type'], false, true, false);
        $canal->exchange_declare($config['dead_letter_exchange'], 'topic', false, true, false);

        $canal->queue_declare(
            $queue,
            false,
            true,
            false,
            false,
            false,
            ['x-dead-letter-exchange' => ['S', $config['dead_letter_exchange']]],
        );

        foreach (self::ROUTING_KEYS as $cle) {
            $canal->queue_bind($queue, $config['exchange'], $cle);
        }

        $canal->basic_qos(0, 10, false);

        $canal->basic_consume(
            $queue,
            '',
            false,
            false,
            false,
            false,
            function (AMQPMessage $message) use ($traitement) {
                try {
                    $enveloppe = json_decode($message->getBody(), true, 512, JSON_THROW_ON_ERROR);

                    if (! is_array($enveloppe)) {
                        throw new \InvalidArgumentException('Corps de message JSON non exploitable.');
                    }

                    $resultat = $traitement->traiter($enveloppe);

                    $this->line(sprintf(
                        '[%s] %s (evenement %s)',
                        $resultat,
                        $enveloppe['type'] ?? '?',
                        $enveloppe['evenement_id'] ?? '?',
                    ));

                    $message->ack();
                } catch (\Throwable $exception) {
                    $this->error('Échec du traitement, envoi en DLQ : '.$exception->getMessage());
                    $message->nack(false);
                }
            },
        );

        $this->info('En attente d’événements (Ctrl+C pour arrêter).');

        while ($canal->is_consuming()) {
            $canal->wait();
        }

        $canal->close();
        $connexion->close();

        return self::SUCCESS;
    }
}
