<?php

namespace App\Providers;

use App\Events\FournisseurReactive;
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
        Event::listen(FournisseurSuspendu::class, PublieEvenementRabbitMq::class);
        Event::listen(FournisseurReactive::class, PublieEvenementRabbitMq::class);
    }
}
