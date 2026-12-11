<?php

namespace App\Http\Controllers;

use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página a la que lleva el QR del ticket (F4-Q04). La URL va firmada y vence al terminar
 * el día del turno, así no se pueden recorrer otros turnos cambiando el número.
 * El seguimiento en vivo (polling) llega con F4-D05.
 */
final class SeguimientoController extends Controller
{
    public function __invoke(Turno $turno): Response
    {
        $turno->loadMissing('servicio.padre', 'caja');
        $delante = $turno->estado === EstadoTurno::Pendiente
            ? Turno::query()
                ->delDia($turno->fecha_operacion)
                ->where('servicio_id', $turno->servicio_id)
                ->where('estado', EstadoTurno::Pendiente->value)
                ->where(fn ($q) => $q->where('orden_cola', '<', $turno->orden_cola)
                    ->orWhere(fn ($q) => $q->where('orden_cola', $turno->orden_cola)->where('id', '<', $turno->id)))
                ->count()
            : null;

        $servicio = $turno->servicio;

        return Inertia::render('Seguimiento/Turno', [
            'turno' => [
                'codigo' => $turno->codigo_completo,
                'servicio' => $servicio->padre === null ? $servicio->nombre : "{$servicio->padre->nombre} · {$servicio->nombre}",
                'estado' => $turno->estado->value,
                'prioritario' => $turno->esPrioritario(),
                'delante' => $delante,
                'caja' => $turno->estado === EstadoTurno::Llamado ? $turno->caja?->numero_caja : null,
            ],
        ]);
    }
}
