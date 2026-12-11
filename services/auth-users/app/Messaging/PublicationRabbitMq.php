<?php

namespace App\Messaging;

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

/**
 * Publication sur l'exchange topic durable "souk.events", avec publisher
 * confirms : la méthode ne rend la main qu'une fois le message acquitté par
 * RabbitMQ. Toute indisponibilité remonte en exception — on ne masque jamais
 * une perte d'événement par une valeur par défaut.
 */
class PublicationRabbitMq
{
    public function publier(string $type, array $enveloppe): void
    {
        $config = config('rabbitmq');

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
            3.0,
            3.0,
        );

        try {
            $canal = $connexion->channel();
            $canal->exchange_declare(
                $config['exchange'],
                $config['exchange_type'],
                false,
                true,
                false,
            );

            $canal->confirm_select();

            $message = new AMQPMessage(
                json_encode($enveloppe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                [
                    'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                    'content_type' => 'application/json',
                    'message_id' => $enveloppe['evenement_id'],
                    'correlation_id' => $enveloppe['correlation_id'],
                    'type' => $type,
                ],
            );

            $canal->basic_publish($message, $config['exchange'], $type);
            $canal->wait_for_pending_acks(5.0);
            $canal->close();
        } finally {
            $connexion->close();
        }
    }
}
