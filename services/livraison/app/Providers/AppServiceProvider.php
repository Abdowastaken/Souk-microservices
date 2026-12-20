<?php

namespace App\Providers;

use App\Events\LivraisonEchouee;
use App\Events\LivraisonLivree;
use App\Listeners\PublieEvenementRabbitMq;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Événements métier publiés sur RabbitMQ (exchange souk.events).
        // Enregistrement explicite : la découverte automatique est désactivée
        // dans bootstrap/app.php (sinon chaque événement serait publié deux fois).
        Event::listen(LivraisonLivree::class, PublieEvenementRabbitMq::class);
        Event::listen(LivraisonEchouee::class, PublieEvenementRabbitMq::class);
    }
}
