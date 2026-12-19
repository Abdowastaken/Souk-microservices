<?php

use PHPOpenSourceSaver\JWTAuth\Providers\Auth\Illuminate;
use PHPOpenSourceSaver\JWTAuth\Providers\JWT\Lcobucci;

/*
|--------------------------------------------------------------------------
| Configuration JWT — identique dans les 5 services
|--------------------------------------------------------------------------
|
| Le jeton est signé en HS256 avec JWT_SECRET, valeur partagée par tous les
| services via docker-compose.yml : chaque service peut donc vérifier un jeton
| émis par auth-users sans appel réseau (authentification stateless).
|
| Le mécanisme de blacklist est désactivé : aucun état n'est stocké en base ni
| en cache applicatif. Une déconnexion est purement côté client, la suspension
| d'un compte étant vérifiée à la connexion (claim "statut").
|
*/

return [

    'secret' => env('JWT_SECRET'),

    'keys' => [
        'public' => env('JWT_PUBLIC_KEY'),
        'private' => env('JWT_PRIVATE_KEY'),
        'passphrase' => env('JWT_PASSPHRASE'),
    ],

    'ttl' => (int) env('JWT_TTL', 120),

    'refresh_iat' => env('JWT_REFRESH_IAT', false),
    'refresh_ttl' => (int) env('JWT_REFRESH_TTL', 20160),

    'algo' => env('JWT_ALGO', 'HS256'),

    'required_claims' => [
        'iss',
        'iat',
        'exp',
        'nbf',
        'sub',
        'jti',
    ],

    'persistent_claims' => [
        'role',
        'marche_id',
        'statut',
    ],

    'lock_subject' => true,

    'leeway' => (int) env('JWT_LEEWAY', 0),

    'blacklist_enabled' => false,

    'blacklist_grace_period' => 0,

    'show_black_list_exception' => false,

    'decrypt_cookies' => false,

    'cookie_key_name' => 'token',

    'providers' => [
        'jwt' => Lcobucci::class,
        'auth' => Illuminate::class,
        'storage' => PHPOpenSourceSaver\JWTAuth\Providers\Storage\Illuminate::class,
    ],
];
