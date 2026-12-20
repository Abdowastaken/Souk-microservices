<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Destination d'une livraison (repère posé par le client sur la carte)
    |--------------------------------------------------------------------------
    |
    | Rectangle englobant du Maroc (provinces du Sud comprises) : une
    | destination hors de ce cadre est refusée (422) à la validation du panier.
    |
    */

    'cadre_maroc' => [
        'latitude_min' => (float) env('MAROC_LATITUDE_MIN', 20.5),
        'latitude_max' => (float) env('MAROC_LATITUDE_MAX', 36.1),
        'longitude_min' => (float) env('MAROC_LONGITUDE_MIN', -17.3),
        'longitude_max' => (float) env('MAROC_LONGITUDE_MAX', -0.9),
    ],

];
