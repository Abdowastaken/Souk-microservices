<?php

namespace App\Listeners;

use App\Events\EvenementDomaine;
use App\Messaging\Enveloppe;
use App\Messaging\PublicationRabbitMq;

/**
 * Publie l'événement métier sur RabbitMQ (exchange souk.events).
 * Enregistré explicitement dans AppServiceProvider pour être neutralisable
 * par Event::fake() dans les tests.
 */
class PublieEvenementRabbitMq
{
    public function __construct(private readonly PublicationRabbitMq $publication) {}

    public function handle(EvenementDomaine $evenement): void
    {
        $this->publication->publier($evenement->type(), Enveloppe::construire($evenement));
    }
}
