<?php

namespace App\Modules\Queue\Actions;

use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\Prioridad;
use App\Modules\Queue\Models\Turno;
use App\Shared\Database\Transaccion;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Carbon;

/**
 * Emite un turno (F4-Q02, F4-Q03) con numeración diaria atómica por servicio.
 *
 * - La secuencia es por servicio de origen y día operativo, sin importar la prioridad:
 *   normal y prioritario comparten números (AC-001, AC-002…) y cada día empieza en 1.
 * - La fila del servicio se bloquea (lockForUpdate) mientras se calcula el siguiente
 *   número, así dos kioskos a la vez no sacan el mismo; el índice único es el respaldo.
 *   El heredado calculaba el número sin transacción y podía repetirlo (UBA-F-002).
 * - Solo se emite en servicios activos, sin subservicios y con código. Si el servicio no
 *   pregunta prioridad, el turno es normal.
 */
final class EmitirTurno
{
    public function __invoke(Servicio $servicio, Prioridad $prioridad = Prioridad::Normal): Turno
    {
        return Transaccion::conReintentos(function () use ($servicio, $prioridad): Turno {
            $servicio = Servicio::query()->lockForUpdate()->findOrFail($servicio->id);

            $this->validar($servicio);

            $ahora = Carbon::now();
            $dia = $ahora->toDateString();
            $ultimo = Turno::query()->where('servicio_origen_id', $servicio->id)->delDia($dia)->max('numero');
            $numero = (int) $ultimo + 1;

            return Turno::query()->create([
                'codigo' => (string) $servicio->codigo,
                'numero' => $numero,
                'servicio_id' => $servicio->id,
                'servicio_origen_id' => $servicio->id,
                'fecha_operacion' => $dia,
                'orden_cola' => $numero,
                'prioridad' => ($servicio->requiere_priorizacion ? $prioridad : Prioridad::Normal)->value,
                'fecha_creacion' => $ahora,
            ]);
        });
    }

    private function validar(Servicio $servicio): void
    {
        if ($servicio->estado !== EstadoServicio::Activo) {
            throw new BusinessRuleException("«{$servicio->nombre}» no está disponible en este momento.", 'servicio_inactivo');
        }

        if ($servicio->subservicios()->where('estado', EstadoServicio::Activo->value)->exists()) {
            throw new BusinessRuleException("Elija una de las opciones de «{$servicio->nombre}».", 'servicio_con_subservicios');
        }

        if ($servicio->codigo === null || $servicio->codigo === '') {
            throw new BusinessRuleException(
                "«{$servicio->nombre}» no tiene código de turno. Pida ayuda en ventanilla.",
                'servicio_sin_codigo',
            );
        }
    }
}
