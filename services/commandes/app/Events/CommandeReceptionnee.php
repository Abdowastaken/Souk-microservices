<?php

namespace App\Events;

use Illuminate\Support\Str;

/**
 * Réception d'une commande (même partielle en cas de litige).
 *
 * L'événement embarque les quantités réellement reçues : stock-ventes peut
 * alimenter l'inventaire du marchand sans rappeler commandes. Il est publié
 * aussi en cas de litige, pour que les quantités valides entrent en stock.
 */
class CommandeReceptionnee implements EvenementDomaine
{
    public readonly string $correlationId;

    public readonly string $evenementId;

    /**
     * @param  array<int, array{produit_id: string, produit_nom: string, quantite_recue_kg: string, prix_kg: string}>  $lignes
     */
    public function __construct(
        public readonly string $commandeId,
        public readonly string $marchandId,
        public readonly string $marcheId,
        public readonly array $lignes,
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
        return 'commande.receptionnee';
    }

    public function correlationId(): string
    {
        return $this->correlationId;
    }

    public function payload(): array
    {
        return [
            'commande_id' => $this->commandeId,
            'marchand_id' => $this->marchandId,
            'marche_id' => $this->marcheId,
            'lignes' => $this->lignes,
        ];
    }
}
