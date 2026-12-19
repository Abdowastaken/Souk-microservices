<?php

namespace App\Providers;

use App\Events\CommandeClientEvenement;
use App\Events\CommandeReceptionnee;
use App\Events\FournisseurSuspendu;
use App\Listeners\PublieEvenementRabbitMq;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Événements métier publiés sur RabbitMQ (exchange souk.events).
        // Enregistrement explicite : la découverte automatique est désactivée
        // dans bootstrap/app.php (sinon chaque événement serait publié deux fois).
        Event::listen(CommandeReceptionnee::class, PublieEvenementRabbitMq::class);
        Event::listen(FournisseurSuspendu::class, PublieEvenementRabbitMq::class);
        Event::listen(CommandeClientEvenement::class, PublieEvenementRabbitMq::class);
    }
}
