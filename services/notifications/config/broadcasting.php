<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Diffusion temps réel (Laravel Reverb)
    |--------------------------------------------------------------------------
    |
    | L'API et le consommateur publient sur le serveur Reverb par son API HTTP
    | (protocole Pusher), sur le réseau Docker : http://notifications-reverb:8080
    | /apps/{app_id}/events. Aucun préfixe de chemin : le SDK Pusher l'ignorerait
    | (Guzzle remplace le chemin de base par /apps/...). Le préfixe public /ws
    | est retiré par la gateway.
    |
    */

    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST', 'notifications-reverb'),
                'port' => (int) env('REVERB_PORT', 8080),
                'scheme' => env('REVERB_SCHEME', 'http'),
                'useTLS' => env('REVERB_SCHEME', 'http') === 'https',
            ],
            'client_options' => [
                // Une diffusion ne doit jamais bloquer le consommateur.
                'timeout' => 3,
                'connect_timeout' => 2,
            ],
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
