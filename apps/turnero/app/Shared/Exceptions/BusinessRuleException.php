<?php

namespace App\Shared\Exceptions;

use RuntimeException;

/**
 * Una regla de negocio impide la acción (caja ocupada, sesión activa en otro equipo,
 * asesor en canal no presencial...). No es un fallo del sistema: no se reporta en el log
 * y llega al cliente con su mensaje y su código.
 */
class BusinessRuleException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 409,
    ) {
        parent::__construct($message);
    }
}
