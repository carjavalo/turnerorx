<?php

namespace App\Modules\Queue\Actions;

use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use App\Shared\Database\Transaccion;

/**
 * llamado -> aplazado (F4-Q07): el paciente no llegó o debe volver. Sale de la cola normal
 * y queda en «Aplazados» para volver a llamarlo. Conserva caja, asesor y hora del llamado
 * (el heredado borraba fecha_llamado).
 */
final class AplazarTurno
{
    public function __invoke(int $asesorId, Turno $turno): Turno
    {
        return Transaccion::conReintentos(function () use ($asesorId, $turno): Turno {
            ReglasDeLlamado::bloquearServicios([$turno->servicio_id]);
            $turno = Turno::query()->lockForUpdate()->findOrFail($turno->id);
            ReglasDeLlamado::exigirTurnoPropioLlamado($turno, $asesorId);

            $turno->update([
                'estado' => EstadoTurno::Aplazado,
                'duracion_atencion' => ReglasDeLlamado::segundosDesdeLlamado($turno),
            ]);

            return $turno;
        });
    }
}
