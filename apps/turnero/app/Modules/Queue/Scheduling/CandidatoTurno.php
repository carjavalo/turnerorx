<?php

namespace App\Modules\Queue\Scheduling;

/**
 * Lo mínimo que necesita el PriorityScheduler de un turno pendiente.
 * `orden` es orden_cola (igual al número salvo en turnos transferidos).
 */
final readonly class CandidatoTurno
{
    public function __construct(
        public int $id,
        public int $orden,
        public bool $prioritario,
    ) {}
}
