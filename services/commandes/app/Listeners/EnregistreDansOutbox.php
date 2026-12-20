<?php

namespace App\Listeners;

use App\Events\EvenementDomaine;
use App\Messaging\Outbox;

/**
 * Écrit l'événement dans l'outbox (même transaction que la transition qui
 * l'émet) au lieu de le publier directement : RabbitMQ peut être indisponible
 * sans que l'événement soit perdu ni que la transition échoue. Le relais
 * outbox:relayer le publie ensuite.
 */
class EnregistreDansOutbox
{
    public function handle(EvenementDomaine $evenement): void
    {
        Outbox::enregistrer($evenement);
    }
}
