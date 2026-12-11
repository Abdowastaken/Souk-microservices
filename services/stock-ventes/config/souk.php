<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Identité du microservice
    |--------------------------------------------------------------------------
    */

    'service' => 'stock-ventes',

    'base_de_donnees' => 'stock_ventes_db',

    'prefixe_api' => '/api/stock',

    /*
    |--------------------------------------------------------------------------
    | Appels serveur à serveur
    |--------------------------------------------------------------------------
    |
    | stock-ventes ne dépend d'aucun autre service pour son fonctionnement :
    | les réceptions arrivent par événement RabbitMQ. Les URLs restent
    | déclarées pour les phases suivantes.
    |
    */

    'service_token' => env('SERVICE_TOKEN'),

    'timeout_interne' => (int) env('INTERNAL_HTTP_TIMEOUT', 3),

    'urls' => [
        'auth_users' => env('AUTH_USERS_URL', 'http://auth-users:8000'),
        'marche' => env('MARCHE_URL', 'http://marche:8000'),
        'catalogue' => env('CATALOGUE_URL', 'http://catalogue:8000'),
        'commandes' => env('COMMANDES_URL', 'http://commandes:8000'),
        'stock_ventes' => env('STOCK_VENTES_URL', 'http://stock-ventes:8000'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Données de démonstration
    |--------------------------------------------------------------------------
    |
    | Le seeder crée les stocks du marchand dont l'id est fourni par auth-users.
    |
    */

    'demo_marchand_id' => (int) env('DEMO_MARCHAND_ID', 3),

];
