<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Erreur métier explicite : rendue au format {"erreur", "code"} avec le statut
 * HTTP fourni (stock insuffisant, vente déjà confirmée, etc.).
 */
class ConflitMetier extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $codeErreur,
        public readonly int $statut = 409,
    ) {
        parent::__construct($message);
    }
}
