<?php

namespace Tests\Support;

use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

/**
 * Sujet minimal pour émettre un JWT de test sans dépendre d'un modèle
 * utilisateur local (marche et catalogue ne possèdent pas cette table).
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
