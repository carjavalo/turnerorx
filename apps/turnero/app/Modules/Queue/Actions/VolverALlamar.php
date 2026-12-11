<?php

namespace App\Modules\Queue\Actions;

use App\Modules\Catalog\Models\Caja;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\TipoLlamado;
use App\Modules\Queue\Models\LlamadoTurno;
use App\Modules\Queue\Models\Turno;
use App\Shared\Database\Transaccion;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Carbon;

/**
 * aplazado -> llamado (F4-Q07). Cualquier asesor que atienda ese servicio puede volver a
 * llamar un aplazado del día, como en el heredado; se anuncia de nuevo en la TV.
 */
final class VolverALlamar
{
    /**
     * @param  list<int>  $servicioIds
     */
    public function __invoke(int $asesorId, Caja $caja, Turno $turno, array $servicioIds): Turno
    {
        return Transaccion::conReintentos(function () use ($asesorId, $caja, $turno, $servicioIds): Turno {
            $caja = ReglasDeLlamado::bloquearCaja($caja);
            ReglasDeLlamado::bloquearServicios([$turno->servicio_id]);
            ReglasDeLlamado::exigirSinTurnoEnCurso($asesorId);
            $turno = Turno::query()->lockForUpdate()->findOrFail($turno->id);

            if ($turno->estado !== EstadoTurno::Aplazado
                || $turno->fecha_operacion !== Carbon::now()->toDateString()
                || ! in_array($turno->servicio_id, $servicioIds, true)) {
                throw new BusinessRuleException("El turno {$turno->codigo_completo} ya no está aplazado.", 'turno_no_disponible');
            }

            $turno->update([
                'estado' => EstadoTurno::Llamado,
                'caja_id' => $caja->id,
                'asesor_id' => $asesorId,
                'fecha_llamado' => Carbon::now(),
            ]);
            LlamadoTurno::registrar($turno, $caja, TipoLlamado::VolverALlamar);

            return $turno;
        });
    }
}
