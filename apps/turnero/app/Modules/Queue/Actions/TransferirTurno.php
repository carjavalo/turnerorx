<?php

namespace App\Modules\Queue\Actions;

use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use App\Shared\Database\Transaccion;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Carbon;

/**
 * Pasa el turno que el asesor está atendiendo a otro servicio (F4-Q11, bandera `transfer`).
 *
 * Decisión P-02: es la MISMA fila. Conserva código, número y prioridad; cambia de servicio
 * y de lugar en la cola (`orden_cola`) y vuelve a pendiente. El paso por el servicio de
 * origen (quién lo atendió, en qué caja y cuánto tardó) queda en el historial con el
 * detalle de la transferencia. El heredado lo cerraba y creaba una copia con el mismo código.
 */
final class TransferirTurno
{
    public const PRIMERO = 'primero';

    public const ULTIMO = 'ultimo';

    public function __invoke(int $asesorId, Turno $turno, Servicio $destino, string $posicion): Turno
    {
        return Transaccion::conReintentos(function () use ($asesorId, $turno, $destino, $posicion): Turno {
            ReglasDeLlamado::bloquearServicios([$turno->servicio_id, $destino->id]);
            $turno = Turno::query()->with('servicio')->lockForUpdate()->findOrFail($turno->id);
            ReglasDeLlamado::exigirTurnoPropioLlamado($turno, $asesorId);
            $destino = Servicio::query()->lockForUpdate()->findOrFail($destino->id);

            if ($destino->id === $turno->servicio_id) {
                throw new BusinessRuleException('El turno ya está en ese servicio.', 'mismo_servicio');
            }
            if ($destino->estado !== EstadoServicio::Activo || $destino->subservicios()->where('estado', EstadoServicio::Activo->value)->exists()) {
                throw new BusinessRuleException("No se puede transferir a {$destino->nombre}: elija un servicio activo que atienda turnos.", 'destino_invalido');
            }

            $cola = Turno::query()->delDia(Carbon::now()->toDateString())->where('servicio_id', $destino->id);
            $orden = $posicion === self::PRIMERO
                ? (int) ((clone $cola)->where('estado', EstadoTurno::Pendiente->value)->min('orden_cola') ?? 1) - 1
                : (int) (clone $cola)->max('orden_cola') + 1;

            $turno->contextoHistorial = ['transferencia' => [
                'desde' => $turno->servicio_id,
                'hacia' => $destino->id,
                'asesor_id' => $asesorId,
                'caja_id' => $turno->caja_id,
                'posicion' => $posicion,
                'duracion' => ReglasDeLlamado::segundosDesdeLlamado($turno),
            ]];
            $turno->update([
                'servicio_id' => $destino->id,
                'orden_cola' => $orden,
                'estado' => EstadoTurno::Pendiente,
                'caja_id' => null,
                'asesor_id' => null,
                'fecha_llamado' => null,
                'duracion_atencion' => null,
                'observaciones' => "Transferido desde {$turno->servicio->nombre}",
            ]);

            return $turno;
        });
    }
}
