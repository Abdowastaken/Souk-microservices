<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Identité du microservice
    |--------------------------------------------------------------------------
    */

    'service' => 'marche',

    'base_de_donnees' => 'marche_db',

    'prefixe_api' => '/api/marche',

    /*
    |--------------------------------------------------------------------------
    | Appels serveur à serveur
    |--------------------------------------------------------------------------
    |
    | URLs internes Docker uniquement. Le jeton de service protège /interne/*
    | et l'endpoint de consultation des règles d'un marché.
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

];
