<?php

namespace App\Modules\Queue\Services;

use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\Prioridad;
use App\Modules\Queue\Models\Turno;
use App\Modules\Queue\Models\TurnoHistorial;
use Illuminate\Support\Collection;

/**
 * Lo que el asesor atendió en un día (F4-Q12): cifras, por servicio y el detalle turno a
 * turno. Los transferidos salen del historial, porque la fila ya pasó a otro servicio (P-02).
 */
final class HistorialAsesor
{
    /**
     * @return array<string, mixed>
     */
    public function para(int $asesorId, string $dia): array
    {
        $propios = Turno::query()
            ->delDia($dia)
            ->where('asesor_id', $asesorId)
            ->whereIn('estado', [EstadoTurno::Llamado->value, EstadoTurno::Atendido->value, EstadoTurno::Aplazado->value])
            ->whereNotNull('fecha_llamado')
            ->get();

        /** @var Collection<int, TurnoHistorial> $transferencias */
        $transferencias = TurnoHistorial::query()
            ->where('fecha_operacion', $dia)
            ->where('datos_adicionales->transferencia->asesor_id', $asesorId)
            ->get();

        $nombres = Servicio::withTrashed()->with('padre')->get()->mapWithKeys(fn (Servicio $s) => [
            $s->id => $s->padre === null ? $s->nombre : "{$s->padre->nombre} · {$s->nombre}",
        ]);

        $filas = $propios->map(fn (Turno $t) => [
            'clave' => "t{$t->id}",
            'codigo' => $t->codigo_completo,
            'servicio' => $nombres[$t->servicio_id] ?? '',
            'estado' => $t->estado->value,
            'prioritario' => $t->esPrioritario(),
            'hora' => $t->fecha_llamado?->toIso8601String(),
            'duracion' => $t->duracion_atencion,
            'detalle' => null,
        ])->concat($transferencias->map(function (TurnoHistorial $h) use ($nombres) {
            $tr = $h->datos_adicionales['transferencia'] ?? ['desde' => 0, 'hacia' => 0, 'duracion' => 0];

            return [
                'clave' => "h{$h->id}",
                'codigo' => Turno::formatearCodigo($h->codigo, $h->numero),
                'servicio' => $nombres[$tr['desde']] ?? '',
                'estado' => 'transferido',
                'prioritario' => $h->prioridad >= Prioridad::UMBRAL_PRIORITARIA,
                'hora' => $h->fecha_backup->toIso8601String(),
                'duracion' => $tr['duracion'],
                'detalle' => 'A '.($nombres[$tr['hacia']] ?? 'otro servicio'),
            ];
        }))->sortByDesc('hora')->values();

        $atendidos = $propios->where('estado', EstadoTurno::Atendido);
        $duraciones = $atendidos->pluck('duracion_atencion')->filter(fn ($d) => $d !== null);

        return [
            'dia' => $dia,
            'cifras' => [
                'atendidos' => $atendidos->count(),
                'aplazados' => $propios->where('estado', EstadoTurno::Aplazado)->count(),
                'transferidos' => $transferencias->count(),
                'promedio_segundos' => $duraciones->isEmpty() ? null : (int) round($duraciones->avg()),
                'prioritarios' => $atendidos->filter(fn (Turno $t) => $t->esPrioritario())->count(),
            ],
            'porServicio' => $atendidos->groupBy('servicio_id')->map(fn (Collection $g, int $id) => [
                'servicio' => $nombres[$id] ?? '',
                'atendidos' => $g->count(),
            ])->sortByDesc('atendidos')->values()->all(),
            'turnos' => $filas->all(),
        ];
    }
}
