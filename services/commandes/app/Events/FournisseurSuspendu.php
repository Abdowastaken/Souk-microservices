<?php

namespace App\Events;

use Illuminate\Support\Str;

/**
 * Suspension d'un fournisseur sur un marché (décidée par un responsable)
 * ou globalement (marche_id NULL, décision admin).
 */
class FournisseurSuspendu implements EvenementDomaine
{
    public readonly string $correlationId;

    public readonly string $evenementId;

    public function __construct(
        public readonly string $fournisseurId,
        public readonly string $utilisateurId,
        public readonly ?string $marcheId = null,
        public readonly ?string $motif = null,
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
        return 'fournisseur.suspendu';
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
            'motif' => $this->motif,
        ];
    }
}
