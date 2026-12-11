<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes internes (appels serveur à serveur)
|--------------------------------------------------------------------------
|
| Aucune route interne propre à marche en phase 2 : la consultation des règles
| passe par /api/marche/marches/{id}/regles, protégée par le jeton de service
| ou un JWT (voir routes/api.php). Ce fichier reste monté pour les phases
| suivantes (ex. vérification d'un abonnement avant acceptation de commande).
|
*/
