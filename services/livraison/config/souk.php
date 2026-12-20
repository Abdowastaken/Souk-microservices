<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Identité du microservice
    |--------------------------------------------------------------------------
    */

    'service' => 'livraison',

    'base_de_donnees' => 'livraison_db',

    'prefixe_api' => '/api/livraison',

    /*
    |--------------------------------------------------------------------------
    | Appels serveur à serveur
    |--------------------------------------------------------------------------
    |
    | URLs internes Docker uniquement. livraison crée ses missions à partir de
    | commande.prete_a_livrer (RabbitMQ) et expose une création interne pour
    | les services autorisés. Les URLs restent déclarées pour les phases
    | suivantes.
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
        'livraison' => env('LIVRAISON_URL', 'http://livraison:8000'),
    ],

];
