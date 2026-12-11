<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes internes (appels serveur à serveur)
|--------------------------------------------------------------------------
|
| Accessibles uniquement en direct sur http://<service>:8000/interne/...
| Elles ne sont pas routées par la gateway Nginx.
|
| À partir de la phase 2, chaque route sera protégée par le jeton de service
| (SERVICE_TOKEN) et utilisée pour les vérifications immédiates ou les
| réservations de stock.
|
*/

// Aucune route interne en phase 1 (fondations).
