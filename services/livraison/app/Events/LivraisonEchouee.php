<?php

namespace App\Events;

use Illuminate\Support\Str;

/**
 * Mission de livraison en échec (client absent, adresse introuvable, etc.).
 * motif est obligatoire et repris dans le payload pour que commandes puisse
 * informer le client.
 */
class LivraisonEchouee implements EvenementDomaine
{
    public readonly string $correlationId;

    public readonly string $evenementId;

    public function __construct(
        public readonly string $livraisonId,
        public readonly string $commandeId,
        public readonly string $livreurId,
        public readonly string $motif,
        ?string $correlationId = null,
        ?string $evenementId = null,
    ) {
        $this->correlationId = $correlationId ?? (string) Str::uuid();
        $this->evenementId = $evenementId ?? (string) Str::uuid();
    }

    public function evenementId(): string
    {
        return $this->evenementId;
    }

    public function type(): string
    {
        return 'livraison.echouee';
    }

    public function correlationId(): string
    {
        return $this->correlationId;
    }

    public function payload(): array
    {
        return [
            'livraison_id' => $this->livraisonId,
            'commande_id' => $this->commandeId,
            'livreur_id' => $this->livreurId,
            'motif' => $this->motif,
        ];
    }
}
