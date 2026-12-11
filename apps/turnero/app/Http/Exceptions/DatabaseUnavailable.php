<?php

namespace App\Http\Exceptions;

use Illuminate\Database\DetectsLostConnections;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/**
 * Reconoce cuándo un error se debe a que la base de datos no responde (caída,
 * credenciales, base inexistente) para responder 503 en lugar de un 500 con detalle SQL.
 * La excepción original se sigue registrando en el log.
 */
final class DatabaseUnavailable
{
    use DetectsLostConnections;

    /** Códigos de conexión de MySQL/MariaDB: acceso denegado, base desconocida, sin servidor. */
    private const CONNECTION_ERROR_CODES = [1044, 1045, 1049, 2002, 2003, 2005, 2006, 2013];

    public function matches(Throwable $e): bool
    {
        if (! $e instanceof QueryException && ! $e instanceof PDOException) {
            return false;
        }

        if ($this->causedByLostConnection($e)) {
            return true;
        }

        if (in_array($e->errorInfo[1] ?? null, self::CONNECTION_ERROR_CODES, true)) {
            return true;
        }

        return (bool) preg_match('/SQLSTATE\[HY000\] \[(\d+)\]/', $e->getMessage(), $match)
            && in_array((int) $match[1], self::CONNECTION_ERROR_CODES, true);
    }
}
