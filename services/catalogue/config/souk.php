<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Identité du microservice
    |--------------------------------------------------------------------------
    */

    'service' => 'catalogue',

    'base_de_donnees' => 'catalogue_db',

    'prefixe_api' => '/api/catalogue',

    /*
    |--------------------------------------------------------------------------
    | Appels serveur à serveur
    |--------------------------------------------------------------------------
    |
    | URLs internes Docker uniquement. catalogue interroge auth-users pour
    | connaître le statut de validation d'un fournisseur.
    |
    */

    'service_token' => env('SERVICE_TOKEN'),

    'timeout_interne' => (int) env('INTERNAL_HTTP_TIMEOUT', 3),

    /*
    |--------------------------------------------------------------------------
    | Données de démonstration
    |--------------------------------------------------------------------------
    |
    | Identifiants des profils fournisseurs créés par le seeder d'auth-users.
    | Aucune FK croisée : ce sont des BIGINT copiés, configurables via l'env.
    |
    */

    'demo_fournisseur_ids' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('DEMO_FOURNISSEUR_IDS', '1,2')),
    ))),

    'urls' => [
        'auth_users' => env('AUTH_USERS_URL', 'http://auth-users:8000'),
        'marche' => env('MARCHE_URL', 'http://marche:8000'),
        'catalogue' => env('CATALOGUE_URL', 'http://catalogue:8000'),
        'commandes' => env('COMMANDES_URL', 'http://commandes:8000'),
        'stock_ventes' => env('STOCK_VENTES_URL', 'http://stock-ventes:8000'),
    ],

];
