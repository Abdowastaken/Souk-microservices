<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Identité du microservice
    |--------------------------------------------------------------------------
    */

    'service' => 'notifications',

    'base_de_donnees' => 'notifications_db',

    'prefixe_api' => '/api/notifications',

    'service_token' => env('SERVICE_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Canaux privés temps réel
    |--------------------------------------------------------------------------
    |
    | Un canal privé par destinataire : private-{prefixe}.{id}. Le préfixe est
    | imposé par le rôle du jeton : un client ne peut s'abonner qu'à
    | private-client.{son id}, un livreur à private-livreur.{son id}, un
    | marchand à private-marchand.{son id}. Aucun autre rôle n'a de canal.
    |
    */

    'canaux' => [
        'client' => 'client',
        'livreur' => 'livreur',
        'marchand' => 'marchand',
    ],

    /** Nom de l'événement diffusé sur les canaux (Echo : .listen('.notification')). */
    'evenement_diffuse' => 'notification',

    /** Taille de page maximale de GET /notifications. */
    'par_page_max' => 50,

];
