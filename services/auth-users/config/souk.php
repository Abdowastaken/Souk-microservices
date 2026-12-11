<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Identité du microservice
    |--------------------------------------------------------------------------
    */

    'service' => 'auth-users',

    'base_de_donnees' => 'utilisateurs_db',

    'prefixe_api' => '/api/auth',

    /*
    |--------------------------------------------------------------------------
    | Appels serveur à serveur
    |--------------------------------------------------------------------------
    |
    | Les URLs internes Docker uniquement : jamais la gateway publique.
    | Le jeton de service protège les routes /interne/*.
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
    | Réinitialisation de mot de passe
    |--------------------------------------------------------------------------
    |
    | Aucun envoi de SMS en phase 2 : en développement (APP_DEBUG), le jeton de
    | réinitialisation est renvoyé dans la réponse pour permettre les tests
    | manuels. À couper explicitement en production.
    |
    */

    'expose_jeton_reinitialisation' => env('SOUK_EXPOSE_JETON_REINITIALISATION', env('APP_DEBUG', false)),

];
