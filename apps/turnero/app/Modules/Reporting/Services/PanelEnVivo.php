<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Catalog\Enums\EstadoCaja;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Services\OcupacionCajas;
use App\Modules\NonPresencial\Models\SesionNoPresencial;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use App\Modules\Reporting\Support\FiltroReporte;
use Illuminate\Support\Carbon;

/**
 * Tablero en vivo del administrador (F4-R02): cifras de hoy, cada caja con quién la
 * atiende y qué turno tiene, y la espera por servicio. Se consulta por polling.
 */
final class PanelEnVivo
{
    public function __construct(
        private readonly MetricasTurnos $metricas,
        private readonly OcupacionCajas $ocupacion,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function estado(): array
    {
        $hoy = Carbon::today()->toDateString();
        $metricas = $this->metricas->calcular(FiltroReporte::hoy());
        $enCurso = Turno::query()->delDia($hoy)->where('estado', EstadoTurno::Llamado->value)->whereNotNull('caja_id')->get()->keyBy('caja_id');
        $fuera = SesionNoPresencial::query()->abiertas()->pluck('actividad', 'user_id');

        $cajas = Caja::query()->where('estado', EstadoCaja::Activa->value)->orderBy('numero_caja')->get()->map(function (Caja $caja) use ($enCurso, $fuera) {
            $asesor = $this->ocupacion->ocupante($caja);
            $turno = $enCurso[$caja->id] ?? null;

            return [
                'id' => $caja->id,
                'numero' => $caja->numero_caja,
                'nombre' => $caja->nombre,
                'asesor' => $asesor?->nombre_completo,
                'turno' => $turno === null ? null : ['codigo' => $turno->codigo_completo, 'desde' => $turno->fecha_llamado?->toIso8601String()],
                'no_presencial' => $asesor === null ? null : ($fuera[$asesor->id] ?? null),
            ];
        })->values()->all();

        $espera = Turno::query()->with('servicio')->delDia($hoy)
            ->whereIn('estado', [EstadoTurno::Pendiente->value, EstadoTurno::Aplazado->value])
            ->get()
            ->groupBy('servicio_id')
            ->map(fn ($g) => [
                'servicio' => $g->first()?->servicio->nombre ?? '',
                'pendientes' => $g->where('estado', EstadoTurno::Pendiente)->count(),
                'aplazados' => $g->where('estado', EstadoTurno::Aplazado)->count(),
                'desde' => $g->where('estado', EstadoTurno::Pendiente)->min('fecha_creacion')?->toIso8601String(),
            ])
            ->sortByDesc('pendientes')
            ->values()
            ->all();

        return [
            'resumen' => $metricas['resumen'],
            'por_hora' => $metricas['por_hora'],
            'cajas' => $cajas,
            'espera' => $espera,
            'hora' => Carbon::now()->toIso8601String(),
        ];
    }
}
