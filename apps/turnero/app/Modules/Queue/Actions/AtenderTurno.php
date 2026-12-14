<?php

namespace App\Modules\Queue\Actions;

use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use App\Shared\Database\Transaccion;
use Illuminate\Support\Carbon;

/**
 * llamado -> atendido (F4-Q07). Guarda cuánto duró la atención desde el llamado (segundos).
 */
final class AtenderTurno
{
    public function __invoke(int $asesorId, Turno $turno): Turno
    {
        return Transaccion::conReintentos(function () use ($asesorId, $turno): Turno {
            ReglasDeLlamado::bloquearServicios([$turno->servicio_id]);
            $turno = Turno::query()->lockForUpdate()->findOrFail($turno->id);
            ReglasDeLlamado::exigirTurnoPropioLlamado($turno, $asesorId);

            $turno->update([
                'estado' => EstadoTurno::Atendido,
                'fecha_atencion' => Carbon::now(),
                'fecha_finalizacion' => Carbon::now(),
                'duracion_atencion' => ReglasDeLlamado::segundosDesdeLlamado($turno),
            ]);

            return $turno;
        });
    }
}
