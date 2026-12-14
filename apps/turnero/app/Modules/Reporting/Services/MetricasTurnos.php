<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\NonPresencial\Models\SesionNoPresencial;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\Prioridad;
use App\Modules\Queue\Models\Turno;
use App\Modules\Queue\Models\TurnoHistorial;
use App\Modules\Reporting\Support\FiltroReporte;
use App\Modules\Reporting\Support\TurnoMedido;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Métricas de turnos y del canal no presencial para un rango de días (F4-R01). Lo mismo
 * que calculaban `ReportesController::generarEstadisticas` y `GraficosController` de los
 * heredados, en un solo lugar y solo lectura.
 *
 * Cada turno cuenta en el servicio donde está ahora. Las transferencias salen del
 * historial (P-02: la fila es la misma) y cuentan para el asesor que transfirió.
 * Espera = de sacar el turno a su primer llamado; atención = `duracion_atencion`.
 */
final class MetricasTurnos
{
    /**
     * @param  int|null  $maxCorreos  cuántos correos van en el correo por correo (los más
     *                                recientes); nulo, todos (el Excel)
     * @return array<string, mixed>
     */
    public function calcular(FiltroReporte $filtro, ?int $maxCorreos = null): array
    {
        $turnos = $this->turnos($filtro);
        $atendidos = $turnos->where('estado', EstadoTurno::Atendido->value);
        $transferencias = $this->transferencias($filtro);
        $servicios = $this->nombresServicios();
        // Con los de la Papelera: lo que hicieron en el periodo sigue a su nombre.
        $asesores = User::withTrashed()->pluck('nombre_completo', 'id');

        return [
            'resumen' => [
                'total' => $turnos->count(),
                'atendidos' => $atendidos->count(),
                'en_espera' => $turnos->whereIn('estado', [EstadoTurno::Pendiente->value, EstadoTurno::Aplazado->value])->count(),
                'en_atencion' => $turnos->where('estado', EstadoTurno::Llamado->value)->count(),
                'cancelados' => $turnos->where('estado', EstadoTurno::Cancelado->value)->count(),
                'transferidos' => $transferencias->count(),
                'prioritarios' => $turnos->where('prioridad', '>=', Prioridad::UMBRAL_PRIORITARIA)->count(),
                'porcentaje_atendidos' => $turnos->isEmpty() ? 0 : round($atendidos->count() / $turnos->count() * 100, 1),
                'espera_promedio' => $this->promedio($turnos->pluck('espera')),
                'atencion_promedio' => $this->promedio($atendidos->pluck('duracion_atencion')),
                'atencion_total' => (int) $atendidos->sum('duracion_atencion'),
            ],
            'por_dia' => $this->porDia($filtro, $turnos),
            'por_hora' => $this->porHora($turnos),
            'por_dia_semana' => $this->porDiaSemana($turnos),
            'por_servicio' => $turnos->groupBy('servicio_id')->map(fn (Collection $g, int $id) => [
                'id' => $id,
                'nombre' => $servicios[$id] ?? 'Servicio eliminado',
                'total' => $g->count(),
                'atendidos' => $g->where('estado', EstadoTurno::Atendido->value)->count(),
                'espera_promedio' => $this->promedio($g->pluck('espera')),
                'atencion_promedio' => $this->promedio($g->where('estado', EstadoTurno::Atendido->value)->pluck('duracion_atencion')),
            ])->sortByDesc('total')->values()->all(),
            'por_asesor' => $this->porAsesor($turnos, $transferencias, $this->aplazamientos($filtro), $asesores),
            'no_presencial' => $this->noPresencial($filtro, $asesores, $maxCorreos),
        ];
    }

    /**
     * Columnas justas de los turnos del rango, con la espera ya calculada en segundos.
     *
     * @return Collection<int, TurnoMedido>
     */
    private function turnos(FiltroReporte $filtro): Collection
    {
        return Turno::query()
            ->toBase()
            ->select(['servicio_id', 'asesor_id', 'estado', 'prioridad', 'fecha_operacion', 'fecha_creacion', 'fecha_llamado', 'duracion_atencion'])
            ->whereBetween('fecha_operacion', [$filtro->desde->toDateString(), $filtro->hasta->toDateString()])
            ->when($filtro->servicios !== [], fn ($q) => $q->whereIn('servicio_id', $filtro->servicios))
            ->when($filtro->asesores !== [], fn ($q) => $q->whereIn('asesor_id', $filtro->asesores))
            ->get()
            ->map(function (object $t): TurnoMedido {
                $creado = Carbon::parse($t->fecha_creacion);
                $llamado = $t->fecha_llamado === null ? null : Carbon::parse($t->fecha_llamado);

                return new TurnoMedido(
                    servicio_id: (int) $t->servicio_id,
                    asesor_id: $t->asesor_id === null ? null : (int) $t->asesor_id,
                    estado: (string) $t->estado,
                    prioridad: (int) $t->prioridad,
                    fecha_operacion: substr((string) $t->fecha_operacion, 0, 10),
                    duracion_atencion: $t->duracion_atencion === null ? null : (int) $t->duracion_atencion,
                    espera: $llamado === null ? null : max(0, (int) $creado->diffInSeconds($llamado)),
                    creado: $creado,
                );
            });
    }

    /**
     * Transferencias hechas en el rango (filas del historial con `transferencia`).
     *
     * @return Collection<int, array{desde: int, hacia: int, asesor_id: int, caja_id: int|null, posicion: string, duracion: int}>
     */
    private function transferencias(FiltroReporte $filtro): Collection
    {
        return TurnoHistorial::query()
            ->whereBetween('fecha_operacion', [$filtro->desde->toDateString(), $filtro->hasta->toDateString()])
            ->whereNotNull('datos_adicionales->transferencia->asesor_id')
            ->get(['datos_adicionales'])
            ->map(fn (TurnoHistorial $h) => $h->datos_adicionales['transferencia'] ?? null)
            ->filter()
            ->filter(fn (array $t) => ($filtro->servicios === [] || in_array($t['desde'], $filtro->servicios, true))
                && ($filtro->asesores === [] || in_array($t['asesor_id'], $filtro->asesores, true)))
            ->values();
    }

    /**
     * @param  Collection<int, TurnoMedido>  $turnos
     * @return list<array{dia: string, total: int, atendidos: int}>
     */
    private function porDia(FiltroReporte $filtro, Collection $turnos): array
    {
        $grupos = $turnos->groupBy('fecha_operacion');

        return array_map(fn (string $dia) => [
            'dia' => $dia,
            'total' => isset($grupos[$dia]) ? $grupos[$dia]->count() : 0,
            'atendidos' => isset($grupos[$dia]) ? $grupos[$dia]->where('estado', EstadoTurno::Atendido->value)->count() : 0,
        ], $filtro->dias());
    }

    /**
     * Turnos sacados por hora del día (horas pico). Solo las horas con movimiento y las
     * que quedan entre la primera y la última.
     *
     * @param  Collection<int, TurnoMedido>  $turnos
     * @return list<array{hora: int, total: int}>
     */
    private function porHora(Collection $turnos): array
    {
        if ($turnos->isEmpty()) {
            return [];
        }
        $conteo = $turnos->countBy(fn (TurnoMedido $t) => (int) $t->creado->format('G'));
        $horas = range((int) $conteo->keys()->min(), (int) $conteo->keys()->max());

        return array_map(fn (int $h) => ['hora' => $h, 'total' => (int) ($conteo[$h] ?? 0)], $horas);
    }

    /**
     * @param  Collection<int, TurnoMedido>  $turnos
     * @return list<array{dia: int, total: int}> 1 = lunes … 7 = domingo
     */
    private function porDiaSemana(Collection $turnos): array
    {
        $conteo = $turnos->countBy(fn (TurnoMedido $t) => (int) $t->creado->format('N'));

        return array_map(fn (int $d) => ['dia' => $d, 'total' => (int) ($conteo[$d] ?? 0)], range(1, 7));
    }

    /**
     * Veces que cada asesor aplazó un turno en el rango (del historial: cuenta también los
     * que después volvió a llamar y atendió, F5-01).
     *
     * @return Collection<int, int> asesor_id => veces
     */
    private function aplazamientos(FiltroReporte $filtro): Collection
    {
        return TurnoHistorial::query()
            ->whereBetween('fecha_operacion', [$filtro->desde->toDateString(), $filtro->hasta->toDateString()])
            ->where('estado', EstadoTurno::Aplazado->value)
            ->whereNotNull('datos_adicionales->cambios->estado')
            ->whereNotNull('asesor_id')
            ->when($filtro->servicios !== [], fn ($q) => $q->whereIn('servicio_id', $filtro->servicios))
            ->when($filtro->asesores !== [], fn ($q) => $q->whereIn('asesor_id', $filtro->asesores))
            ->selectRaw('asesor_id, count(*) as veces')
            ->groupBy('asesor_id')
            ->pluck('veces', 'asesor_id')
            ->map(fn ($v): int => (int) $v);
    }

    /**
     * @param  Collection<int, TurnoMedido>  $turnos
     * @param  Collection<int, array{desde: int, hacia: int, asesor_id: int, caja_id: int|null, posicion: string, duracion: int}>  $transferencias
     * @param  Collection<int, int>  $aplazamientos
     * @param  Collection<int, string>  $asesores
     * @return list<array<string, mixed>>
     */
    private function porAsesor(Collection $turnos, Collection $transferencias, Collection $aplazamientos, Collection $asesores): array
    {
        $propios = $turnos->whereNotNull('asesor_id')->groupBy('asesor_id');
        $transferidos = $transferencias->countBy('asesor_id');
        $ids = $propios->keys()->merge($transferidos->keys())->merge($aplazamientos->keys())->unique();

        return $ids->map(function (int $id) use ($propios, $transferidos, $aplazamientos, $asesores) {
            $g = $propios[$id] ?? collect();
            $atendidos = $g->where('estado', EstadoTurno::Atendido->value);

            return [
                'id' => $id,
                'nombre' => $asesores[$id] ?? 'Usuario eliminado',
                'atendidos' => $atendidos->count(),
                'aplazados' => (int) ($aplazamientos[$id] ?? 0),
                'transferidos' => (int) ($transferidos[$id] ?? 0),
                'atencion_promedio' => $this->promedio($atendidos->pluck('duracion_atencion')),
                'atencion_total' => (int) $atendidos->sum('duracion_atencion'),
            ];
        })->sortByDesc('atendidos')->values()->all();
    }

    /**
     * Canal no presencial del rango: sesiones finalizadas por asesor y, de los correos, cuánto
     * esperaron en la bandeja, cuánto tardó la atención y cuánto pasó desde que llegaron
     * hasta que quedaron atendidos.
     *
     * @param  Collection<int, string>  $asesores
     * @return array<string, mixed>
     */
    private function noPresencial(FiltroReporte $filtro, Collection $asesores, ?int $maxCorreos): array
    {
        $sesiones = SesionNoPresencial::query()
            ->whereNotNull('fin')
            ->whereBetween('inicio', [$filtro->desde->copy()->startOfDay(), $filtro->hasta->copy()->endOfDay()])
            ->when($filtro->asesores !== [], fn ($q) => $q->whereIn('user_id', $filtro->asesores))
            ->orderBy('inicio')
            ->get(['user_id', 'inicio', 'fin', 'duracion_segundos', 'espera_segundos', 'resolucion_segundos', 'gmail_message_id', 'remitente', 'asunto', 'fecha_recepcion_correo']);
        $correos = $sesiones->whereNotNull('gmail_message_id');
        $tiempos = fn (Collection $c): array => [
            'espera_promedio' => $this->promedio($c->pluck('espera_segundos')),
            'atencion_promedio' => $this->promedio($c->pluck('duracion_segundos')),
            'resolucion_promedio' => $this->promedio($c->pluck('resolucion_segundos')),
            'resolucion_maxima' => $c->max('resolucion_segundos'),
        ];

        return [
            'sesiones' => $sesiones->count(),
            'correos' => $correos->count(),
            'total_segundos' => (int) $sesiones->sum('duracion_segundos'),
            'correo' => $tiempos($correos),
            'por_asesor' => $sesiones->groupBy('user_id')->map(fn (Collection $g, int $id) => [
                'id' => $id,
                'nombre' => $asesores[$id] ?? 'Usuario eliminado',
                'sesiones' => $g->count(),
                'total_segundos' => (int) $g->sum('duracion_segundos'),
                'correos' => $g->whereNotNull('gmail_message_id')->count(),
                'resolucion_promedio' => $this->promedio($g->whereNotNull('gmail_message_id')->pluck('resolucion_segundos')),
            ])->sortByDesc('total_segundos')->values()->all(),
            // Correo por correo, los más recientes primero: quién lo atendió, cuándo llegó, cuándo
            // quedó atendido, cuánto duró la atención y el tiempo total desde la llegada.
            'correos_detalle' => $correos->sortByDesc(fn (SesionNoPresencial $s) => $s->inicio->getTimestamp())
                ->when($maxCorreos !== null, fn (Collection $c) => $c->take((int) $maxCorreos))
                ->map(fn (SesionNoPresencial $s) => [
                    'asesor' => $asesores[$s->user_id] ?? 'Usuario eliminado',
                    'remitente' => (string) $s->remitente,
                    'asunto' => (string) $s->asunto,
                    'recibido' => $s->fecha_recepcion_correo,
                    'tomado' => $s->inicio,
                    'atendido' => $s->fin,
                    'espera' => $s->espera_segundos,
                    'atencion' => $s->duracion_segundos,
                    'resolucion' => $s->resolucion_segundos,
                ])->values()->all(),
        ];
    }

    /**
     * @return Collection<int, string>
     */
    private function nombresServicios(): Collection
    {
        return Servicio::withTrashed()->with('padre')->get()->mapWithKeys(fn (Servicio $s) => [
            $s->id => $s->padre === null ? $s->nombre : "{$s->padre->nombre} · {$s->nombre}",
        ]);
    }

    /**
     * @param  Collection<int, mixed>  $valores
     */
    private function promedio(Collection $valores): ?int
    {
        $validos = $valores->filter(fn ($v) => $v !== null);

        return $validos->isEmpty() ? null : (int) round($validos->avg());
    }
}
