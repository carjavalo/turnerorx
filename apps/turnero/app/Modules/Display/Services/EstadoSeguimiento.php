<?php

namespace App\Modules\Display\Services;

use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;

/**
 * Estado de un turno para el celular del paciente (F4-Q04, F4-D05): lo abre el QR del
 * ticket y se actualiza por polling. Solo datos del propio turno.
 */
final class EstadoSeguimiento
{
    /**
     * @return array{codigo: string, servicio: string, estado: string, prioritario: bool, delante: int|null, caja: int|null}
     */
    public function para(Turno $turno): array
    {
        $turno->loadMissing('servicio.padre', 'caja');
        $servicio = $turno->servicio;

        return [
            'codigo' => $turno->codigo_completo,
            'servicio' => $servicio->padre === null ? $servicio->nombre : "{$servicio->padre->nombre} · {$servicio->nombre}",
            'estado' => $turno->estado->value,
            'prioritario' => $turno->esPrioritario(),
            'delante' => $turno->estado === EstadoTurno::Pendiente ? $this->delante($turno) : null,
            'caja' => $turno->estado === EstadoTurno::Llamado ? $turno->caja?->numero_caja : null,
        ];
    }

    /**
     * Turnos pendientes del mismo servicio que van antes. Es una aproximación: no simula la
     * regla 5:1 ni los llamados específicos, pero nunca promete menos de los que hay.
     */
    private function delante(Turno $turno): int
    {
        return Turno::query()
            ->delDia($turno->fecha_operacion)
            ->where('servicio_id', $turno->servicio_id)
            ->where('estado', EstadoTurno::Pendiente->value)
            ->where(fn ($q) => $q->where('orden_cola', '<', $turno->orden_cola)
                ->orWhere(fn ($q) => $q->where('orden_cola', $turno->orden_cola)->where('id', '<', $turno->id)))
            ->count();
    }
}
