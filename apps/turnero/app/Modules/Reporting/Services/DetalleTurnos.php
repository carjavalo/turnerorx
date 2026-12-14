<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\Prioridad;
use App\Modules\Queue\Models\Turno;
use App\Modules\Reporting\Support\FiltroReporte;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;

/**
 * Turno por turno del rango, para las exportaciones (F4-R03, F4-R04). Se lee por partes
 * para no cargar meses de turnos en memoria.
 */
final class DetalleTurnos
{
    public const ESTADOS = ['pendiente' => 'En espera', 'llamado' => 'En atención', 'atendido' => 'Atendido', 'aplazado' => 'Aplazado', 'cancelado' => 'Cancelado'];

    /**
     * @return LazyCollection<int, array{codigo: string, servicio: string, origen: string|null, asesor: string, caja: string, estado: string, prioritario: bool, sacado: Carbon, llamado: Carbon|null, finalizado: Carbon|null, espera: int|null, atencion: int|null, observaciones: string}>
     */
    public function filas(FiltroReporte $filtro, ?int $limite = null): LazyCollection
    {
        $servicios = Servicio::withTrashed()->with('padre')->get()->mapWithKeys(fn (Servicio $s) => [
            $s->id => $s->padre === null ? $s->nombre : "{$s->padre->nombre} · {$s->nombre}",
        ]);
        /** @var array<int, string> $asesores */
        $asesores = User::withTrashed()->pluck('nombre_completo', 'id')->all();

        return Turno::query()
            ->with('caja')
            ->whereBetween('fecha_operacion', [$filtro->desde->toDateString(), $filtro->hasta->toDateString()])
            ->when($filtro->servicios !== [], fn ($q) => $q->whereIn('servicio_id', $filtro->servicios))
            ->when($filtro->asesores !== [], fn ($q) => $q->whereIn('asesor_id', $filtro->asesores))
            ->orderBy('fecha_creacion')
            ->orderBy('id')
            ->when($limite !== null, fn ($q) => $q->limit((int) $limite))
            ->lazy(500)
            ->map(fn (Turno $t) => [
                'codigo' => $t->codigo_completo,
                'servicio' => $servicios[$t->servicio_id] ?? '',
                'origen' => $t->servicio_origen_id !== $t->servicio_id ? ($servicios[$t->servicio_origen_id] ?? '') : null,
                'asesor' => $t->asesor_id === null ? '' : ($asesores[$t->asesor_id] ?? ''),
                'caja' => $t->caja === null ? '' : "Caja {$t->caja->numero_caja}",
                'estado' => self::ESTADOS[$t->estado->value],
                'prioritario' => $t->prioridad >= Prioridad::UMBRAL_PRIORITARIA,
                'sacado' => $t->fecha_creacion,
                'llamado' => $t->fecha_llamado,
                'finalizado' => $t->fecha_finalizacion,
                'espera' => $t->fecha_llamado === null ? null : max(0, (int) $t->fecha_creacion->diffInSeconds($t->fecha_llamado)),
                'atencion' => $t->duracion_atencion,
                'observaciones' => (string) $t->observaciones,
            ]);
    }
}
