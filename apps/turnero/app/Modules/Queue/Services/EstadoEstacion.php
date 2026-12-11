<?php

namespace App\Modules\Queue\Services;

use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Actions\ReglasDeLlamado;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\Prioridad;
use App\Modules\Queue\Models\Turno;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lo que ve el asesor en su estación (F4-Q06, F4-Q07): su turno en curso, la cola de sus
 * servicios agrupada para «Llamar siguiente», los aplazados del día y cuántos atendió hoy.
 * Lo usan la página (Inertia) y el polling y las acciones (JSON), con la misma forma.
 */
final class EstadoEstacion
{
    /**
     * @param  list<int>  $servicioIds  servicios que el asesor puede llamar
     * @return array<string, mixed>
     */
    public function para(int $asesorId, array $servicioIds): array
    {
        $dia = Carbon::now()->toDateString();
        $servicios = Servicio::query()->with('padre')->whereKey($servicioIds)->orderBy('orden')->orderBy('nombre')->get();
        $nombre = fn (?int $id): string => $this->nombreCompleto($servicios->firstWhere('id', $id));

        $conteos = Turno::query()
            ->delDia($dia)
            ->whereIn('servicio_id', $servicioIds)
            ->where('estado', EstadoTurno::Pendiente->value)
            ->groupBy('servicio_id')
            ->select('servicio_id', DB::raw('count(*) as total'), DB::raw('sum(case when prioridad >= '.Prioridad::UMBRAL_PRIORITARIA.' then 1 else 0 end) as prioritarios'))
            ->get()
            ->keyBy('servicio_id');

        $grupos = [];
        foreach ($servicios as $s) {
            $clave = $s->servicio_padre_id ?? $s->id;
            $grupos[$clave] ??= ['clave' => $clave, 'nombre' => $s->padre->nombre ?? $s->nombre, 'servicios' => [], 'pendientes' => 0, 'prioritarios' => 0, 'detalle' => []];
            $total = (int) ($conteos[$s->id]->total ?? 0);
            $prioritarios = (int) ($conteos[$s->id]->prioritarios ?? 0);
            $grupos[$clave]['servicios'][] = $s->id;
            $grupos[$clave]['pendientes'] += $total;
            $grupos[$clave]['prioritarios'] += $prioritarios;
            $grupos[$clave]['detalle'][] = ['id' => $s->id, 'nombre' => $s->nombre, 'codigo' => $s->codigo, 'pendientes' => $total];
        }

        $actual = ReglasDeLlamado::turnoEnCurso($asesorId);

        return [
            'turno_actual' => $actual === null ? null : [
                'id' => $actual->id,
                'codigo' => $actual->codigo_completo,
                'servicio' => $nombre($actual->servicio_id) ?: $this->nombreCompleto($actual->servicio),
                'prioritario' => $actual->esPrioritario(),
                'llamado_en' => $actual->fecha_llamado?->toIso8601String(),
            ],
            'grupos' => array_values($grupos),
            'aplazados' => Turno::query()
                ->delDia($dia)
                ->whereIn('servicio_id', $servicioIds)
                ->where('estado', EstadoTurno::Aplazado->value)
                ->orderBy('updated_at')
                ->get()
                ->map(fn (Turno $t) => [
                    'id' => $t->id,
                    'codigo' => $t->codigo_completo,
                    'servicio' => $nombre($t->servicio_id),
                    'prioritario' => $t->esPrioritario(),
                    'aplazado_en' => $t->updated_at?->toIso8601String(),
                ])
                ->all(),
            'atendidos_hoy' => Turno::query()->delDia($dia)->where('asesor_id', $asesorId)->where('estado', EstadoTurno::Atendido->value)->count(),
        ];
    }

    private function nombreCompleto(?Servicio $servicio): string
    {
        if ($servicio === null) {
            return '';
        }

        return $servicio->padre === null ? $servicio->nombre : "{$servicio->padre->nombre} · {$servicio->nombre}";
    }
}
