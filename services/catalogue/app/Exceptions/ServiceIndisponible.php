<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Un service amont (auth-users) est injoignable ou répond en erreur.
 * On ne remplace jamais cette indisponibilité par une valeur par défaut métier.
 */
class ServiceIndisponible extends RuntimeException
{
    public function __construct(string $message = 'Le service auth-users est indisponible.', ?\Throwable $precedent = null)
    {
        parent::__construct($message, 0, $precedent);
    }
}
