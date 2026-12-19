<?php

namespace App\Events;

use Illuminate\Support\Str;

/**
 * Mission de livraison clôturée avec succès par le livreur.
 * Le payload permet à commandes de mettre à jour le statut de la commande
 * client sans joindre livraison_db.
 */
class LivraisonLivree implements EvenementDomaine
{
    public readonly string $correlationId;

    public readonly string $evenementId;

    public function __construct(
        public readonly string $livraisonId,
        public readonly string $commandeId,
        public readonly string $livreurId,
        public readonly string $dateReelle,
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
        return 'livraison.livree';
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
            'date_reelle' => $this->dateReelle,
        ];
    }
}
