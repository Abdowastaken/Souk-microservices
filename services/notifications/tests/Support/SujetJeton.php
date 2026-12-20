<?php

namespace Tests\Support;

use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

/**
 * Sujet minimal pour emettre un JWT de test sans dependre d'un modele
 * utilisateur local (livraison ne possede pas cette table).
 */
final class SujetJeton implements JWTSubject
{
    /**
     * @param  array<string, mixed>  $claims
     */
    public function __construct(
        private readonly string $id,
        private readonly array $claims,
    ) {}

    public function getJWTIdentifier(): mixed
    {
        return $this->id;
    }

    public function getJWTCustomClaims(): array
    {
        return $this->claims;
    }
}
