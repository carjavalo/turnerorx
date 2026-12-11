<?php

namespace App\Shared\Contracts;

/**
 * ¿Hay turnos, vivos o en el historial, que dependan de este servicio, caja o usuario?
 * Lo implementa Queue y lo usan Catalog y Auth antes de eliminar, sin depender de Queue
 * (ARCHITECTURE §4.3). Lo que tiene turnos no se borra: se desactiva.
 */
interface UsoEnTurnos
{
    public function servicioTieneTurnos(int $servicioId): bool;

    public function cajaTieneTurnos(int $cajaId): bool;

    public function usuarioTieneTurnos(int $usuarioId): bool;
}
