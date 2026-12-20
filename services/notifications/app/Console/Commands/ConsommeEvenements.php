<?php

namespace App\Console\Commands;

use App\Messaging\TraitementEvenements;
use Illuminate\Console\Command;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

/**
 * Consommateur RabbitMQ de notifications (événements livraison.* et
 * commande.* listés par RedactionNotifications::TYPES_SUPPORTES).
 *
 * Exchange topic durable "souk.events", queue durable dediee avec
 * dead-letter exchange "souk.events.dlq". Le message n'est acquitte qu'apres
 * la transaction d'ecriture ; en cas d'echec il part en DLQ. Une panne de
 * Reverb n'est pas un echec : la notification reste en base.
 */
class ConsommeEvenements extends Command
{
    protected $signature = 'rabbitmq:consommer {--queue= : Nom de la queue (defaut : souk.notifications.evenements)}';

    protected $description = 'Persiste et diffuse les notifications des livraisons et commandes client';

    private const ROUTING_KEYS = TraitementEvenements::TYPES_SUPPORTES;

    public function handle(TraitementEvenements $traitement): int
    {
        $config = config('rabbitmq');

        $queue = $this->option('queue') ?: $config['queue_prefix'].'.evenements';

        $this->info("Connexion a RabbitMQ {$config['host']}:{$config['port']} — queue {$queue}");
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
                    $this->error('Echec du traitement, envoi en DLQ : '.$exception->getMessage());
                    $message->nack(false);
                }
            },
        );

        $this->info('En attente d’evenements (Ctrl+C pour arreter).');

        while ($canal->is_consuming()) {
            $canal->wait();
        }

        $canal->close();
        $connexion->close();

        return self::SUCCESS;
    }
}
