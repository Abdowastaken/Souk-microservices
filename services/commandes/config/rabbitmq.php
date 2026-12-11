<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Connexion RabbitMQ
    |--------------------------------------------------------------------------
    |
    | Exchange topic durable "souk.events", dead-letter exchange "souk.events.dlq".
    | Chaque consommateur possède sa queue durable et sa table evenements_traites.
    |
    */

    'host' => env('RABBITMQ_HOST', '127.0.0.1'),
    'port' => (int) env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'guest'),
    'password' => env('RABBITMQ_PASSWORD', 'guest'),
    'vhost' => env('RABBITMQ_VHOST', '/'),

    'exchange' => env('RABBITMQ_EXCHANGE', 'souk.events'),
    'exchange_type' => 'topic',
    'dead_letter_exchange' => env('RABBITMQ_DLX', 'souk.events.dlq'),

    'queue_prefix' => 'souk.'.env('SERVICE_NAME', 'service'),
];
