<?php

namespace App\Messaging;

use App\Events\EvenementDomaine;

/**
 * Enveloppe stable des messages RabbitMQ (contrat décrit dans AGENTS.md).
 * L'identifiant provient de l'événement lui-même : republier le même événement
 * réutilise le même evenement_id, ce qui rend la déduplication fiable.
 */
final class Enveloppe
{
    public static function construire(EvenementDomaine $evenement): array
    {
        return [
            'evenement_id' => $evenement->evenementId(),
            'type' => $evenement->type(),
            'survenu_le' => now()->toIso8601String(),
            'correlation_id' => $evenement->correlationId(),
            'payload' => $evenement->payload(),
        ];
    }
}
