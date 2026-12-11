<?php

namespace App\Modules\Reporting\Support;

use Illuminate\Support\Carbon;

/**
 * Un turno reducido a lo que miden los reportes, con la espera ya en segundos.
 */
final readonly class TurnoMedido
{
    public function __construct(
        public int $servicio_id,
        public ?int $asesor_id,
        public string $estado,
        public int $prioridad,
        public string $fecha_operacion,
        public ?int $duracion_atencion,
        public ?int $espera,
        public Carbon $creado,
    ) {}
}
