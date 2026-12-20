<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Identité du microservice
    |--------------------------------------------------------------------------
    */

    'service' => 'commandes',

    'base_de_donnees' => 'commandes_db',

    'prefixe_api' => '/api/commandes',

    /*
    |--------------------------------------------------------------------------
    | Appels serveur à serveur
    |--------------------------------------------------------------------------
    |
    | URLs internes Docker uniquement. commandes appelle auth-users (profil
    | fournisseur), catalogue (offres, réservations) et marche (règles).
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
    | Commandes client (SOUK-36)
    |--------------------------------------------------------------------------
    |
    | Frais de livraison forfaitaires en DH (0 pour un retrait), ajoutés au
    | montant de la commande. Paiement à la remise : pas de paiement en ligne.
    |
    */

    'frais_livraison_dh' => (string) env('FRAIS_LIVRAISON_DH', '10'),

];
