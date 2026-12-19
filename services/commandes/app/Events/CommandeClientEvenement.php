<?php

namespace App\Events;

use Illuminate\Support\Str;

/**
 * Événement métier d'une commande passée par un client (SOUK-37).
 *
 * Publié sur RabbitMQ (exchange souk.events) pour que le service livraison
 * prépare, suive ou annule la livraison correspondante :
 *
 *  - commande.client.validee : le client a validé son panier ;
 *  - commande.client.acceptee : le fournisseur a accepté (livraison à organiser) ;
 *  - commande.client.annulee : refus du fournisseur ou annulation (livraison à annuler).
 *
 * Le contrat de payload est documenté dans docs/EVENEMENTS-COMMANDES-LIVRAISON.md.
 */
class CommandeClientEvenement implements EvenementDomaine
{
    public readonly string $correlationId;

    public readonly string $evenementId;

    /**
     * @param  array<string, mixed>  $payload
     */
    private function __construct(
        private readonly string $type,
        private readonly array $payload,
        ?string $correlationId = null,
        ?string $evenementId = null,
    ) {
        $this->correlationId = $correlationId ?? (string) Str::uuid();
        $this->evenementId = $evenementId ?? (string) Str::uuid();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function validee(array $payload): self
    {
        return new self('commande.client.validee', $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function acceptee(array $payload): self
    {
        return new self('commande.client.acceptee', $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function annulee(array $payload): self
    {
        return new self('commande.client.annulee', $payload);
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
