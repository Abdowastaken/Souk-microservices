<?php

namespace App\Events;

use Illuminate\Support\Str;

/**
 * Réactivation globale d'un fournisseur : le blocage correspondant doit être
 * supprimé chez les consommateurs (catalogue).
 */
class FournisseurReactive implements EvenementDomaine
{
    public readonly string $correlationId;

    public readonly string $evenementId;

    public function __construct(
        public readonly string $fournisseurId,
        public readonly string $utilisateurId,
        public readonly ?string $marcheId = null,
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
        return 'fournisseur.reactive';
    }

    public function correlationId(): string
    {
        return $this->correlationId;
    }

    public function payload(): array
    {
        return [
            'fournisseur_id' => $this->fournisseurId,
            'utilisateur_id' => $this->utilisateurId,
            'marche_id' => $this->marcheId,
        ];
    }
}
