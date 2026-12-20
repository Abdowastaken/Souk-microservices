<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dispatch des livreurs
    |--------------------------------------------------------------------------
    |
    | Une offre à la fois, du livreur le plus proche du marché au plus loin :
    | chaque offre expire après DELAI_OFFRE_S secondes ; au-delà de
    | MAX_OFFRES offres dans un même tour de recherche, la mission passe
    | « sans livreur » et le marchand peut relancer. Sans candidat, la mission
    | reste en recherche pendant DELAI_RECHERCHE_S secondes avant ce passage.
    |
    */

    'delai_offre_s' => (int) env('DELAI_OFFRE_S', 180),

    'max_offres' => (int) env('MAX_OFFRES', 5),

    // Fenêtre d'attente avant de déclarer une course « sans livreur » faute de
    // candidat (le ticker réessaie toutes les intervalle_ticker_s secondes).
    // 0 = comportement immédiat d'origine. Une relance du marchand repart de
    // recherche_depuis_le = maintenant.
    'delai_recherche_s' => (int) env('DELAI_RECHERCHE_S', 0),

    // Une position plus ancienne rend le livreur inéligible.
    'position_peremption_s' => (int) env('POSITION_PEREMPTION_S', 600),

    /*
    |--------------------------------------------------------------------------
    | Arrivée chez le client
    |--------------------------------------------------------------------------
    |
    | Alerte « livreur à moins de RAYON_PROCHE_M mètres » envoyée une seule
    | fois, si la précision GPS est au plus PRECISION_MAX_M mètres. Le livreur
    | peut annuler pour client injoignable DELAI_ATTENTE_CLIENT_MIN minutes
    | après son arrivée.
    |
    */

    'rayon_proche_m' => (int) env('RAYON_PROCHE_M', 100),

    'precision_max_m' => (int) env('PRECISION_MAX_M', 80),

    'delai_attente_client_min' => (int) env('DELAI_ATTENTE_CLIENT_MIN', 10),

    /*
    |--------------------------------------------------------------------------
    | Appels internes mis en cache
    |--------------------------------------------------------------------------
    |
    | Statut de validation d'un livreur (auth-users) et fiche d'un marché
    | (marche) : 60 secondes au plus, pour qu'un livreur refusé ou suspendu
    | perde l'accès rapidement.
    |
    */

    'cache_interne_s' => min(60, (int) env('CACHE_INTERNE_S', 60)),

    // Pause du ticker (expiration des offres, dispatch, outbox), en secondes.
    'intervalle_ticker_s' => (int) env('INTERVALLE_TICKER_S', 2),

];
