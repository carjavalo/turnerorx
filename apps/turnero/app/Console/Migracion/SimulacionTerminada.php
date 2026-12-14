<?php

namespace App\Console\Migracion;

use RuntimeException;

/**
 * Corta la transacción de un ensayo de migración para deshacerla.
 */
final class SimulacionTerminada extends RuntimeException {}
