<?php

namespace App\Events;

use Illuminate\Support\Str;

/**
 * Événement métier d'une commande client, publié sur RabbitMQ (souk.events).
 * Repris de b70cf22 ; les types suivent le contrat réel avec livraison et
 * stock-ventes (docs/EVENEMENTS-COMMANDES-LIVRAISON.md) :
 *
 *  - commande.prete_a_livrer   -> livraison (création de la mission) ;
 *  - commande.client.terminee  -> stock-ventes (vente en ligne) ;
 *  - commande.client.annulee   -> livraison (mission annulée si le livreur
 *    n'a pas encore récupéré la commande) ;
 *  - commande.client.echouee   -> sans consommateur pour l'instant
 *    (décision de stock requise chez le marchand).
 */
class CommandeClientEvenement implements EvenementDomaine
{
    public const TYPES = [
        'commande.prete_a_livrer',
        'commande.client.terminee',
        'commande.client.annulee',
        'commande.client.echouee',
    ];

    public readonly string $correlationId;

    public readonly string $evenementId;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private readonly string $type,
        private readonly array $payload,
        ?string $correlationId = null,
        ?string $evenementId = null,
    ) {
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Type d’événement de commande client inconnu : '.$type);
        }

        $this->correlationId = $correlationId ?? (string) Str::uuid();
        $this->evenementId = $evenementId ?? (string) Str::uuid();
    }

    public function evenementId(): string
    {
        return $this->evenementId;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function correlationId(): string
    {
        return $this->correlationId;
    }

    public function payload(): array
    {
        return $this->payload;
    }
}
