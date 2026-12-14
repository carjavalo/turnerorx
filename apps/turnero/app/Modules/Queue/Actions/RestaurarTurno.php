<?php

namespace App\Modules\Queue\Actions;

use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Devuelve a la cola un turno de hoy que estaba en la Papelera (p. ej. tras un reinicio de
 * emergencia por error). Solo los de hoy: los de otros días ya no tienen cola a la que volver.
 *
 * Un turno que estaba llamado vuelve como pendiente (su asesor pudo haber llamado otro). Si
 * su número ya se volvió a emitir, no se puede restaurar: habría dos turnos con el mismo código.
 */
final class RestaurarTurno
{
    public function __invoke(int $id): Turno
    {
        try {
            return DB::transaction(function () use ($id): Turno {
                $turno = Turno::onlyTrashed()->lockForUpdate()->findOrFail($id);
                if ($turno->fecha_operacion !== Carbon::today()->toDateString()) {
                    throw new BusinessRuleException('Solo se restauran turnos de hoy. Los de otros días se conservan en la Papelera y en el historial.', 'turno_de_otro_dia');
                }
                if ($turno->estado === EstadoTurno::Llamado) {
                    $turno->forceFill(['estado' => EstadoTurno::Pendiente, 'caja_id' => null, 'asesor_id' => null, 'fecha_llamado' => null, 'fecha_atencion' => null]);
                }
                $turno->contextoHistorial = ['restaurado' => true];
                $turno->restore();

                return $turno;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleException('No se puede restaurar: su número ya se volvió a emitir hoy.', 'turno_numero_ocupado');
        }
    }
}
