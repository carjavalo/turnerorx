<?php

namespace App\Modules\Queue\Services;

use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Actions\LlamarSiguiente;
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
    /** Turnos que se listan en la cola general y en el desplegable de cada servicio. */
    public const MAX_COLA = 25;

    /** Tope de pendientes que se leen para los desplegables (la cola de un día cabe de sobra). */
    private const MAX_PENDIENTES = 500;

    public function __construct(private readonly LlamarSiguiente $llamar) {}

    /**
     * @param  list<int>  $servicioIds  servicios que el asesor puede llamar
     * @param  bool  $colaGeneral  sede con cola general (F4-Q09): agrega la lista de turnos y el sugerido
     * @return array<string, mixed>
     */
    public function para(int $asesorId, array $servicioIds, bool $colaGeneral = false): array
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

        // Turnos en espera para el desplegable de cada servicio (como en Fisiatría): una sola
        // consulta, en el orden de la cola, prioritarios arriba.
        $enEspera = Turno::query()
            ->delDia($dia)
            ->whereIn('servicio_id', $servicioIds)
            ->where('estado', EstadoTurno::Pendiente->value)
            ->orderByDesc('prioridad')
            ->orderBy('orden_cola')
            ->orderBy('id')
            ->limit(self::MAX_PENDIENTES)
            ->get();

        $grupos = [];
        foreach ($servicios as $s) {
            $clave = $s->servicio_padre_id ?? $s->id;
            $grupos[$clave] ??= ['clave' => $clave, 'nombre' => $s->padre->nombre ?? $s->nombre, 'servicios' => [], 'pendientes' => 0, 'prioritarios' => 0, 'detalle' => [], 'turnos' => []];
            $total = (int) ($conteos[$s->id]->total ?? 0);
            $prioritarios = (int) ($conteos[$s->id]->prioritarios ?? 0);
            $grupos[$clave]['servicios'][] = $s->id;
            $grupos[$clave]['pendientes'] += $total;
            $grupos[$clave]['prioritarios'] += $prioritarios;
            $grupos[$clave]['detalle'][] = ['id' => $s->id, 'nombre' => $s->nombre, 'codigo' => $s->codigo, 'pendientes' => $total];
        }

        foreach ($enEspera as $t) {
            $s = $servicios->firstWhere('id', $t->servicio_id);
            $clave = $s->servicio_padre_id ?? $t->servicio_id;
            if (! isset($grupos[$clave]) || count($grupos[$clave]['turnos']) >= self::MAX_COLA) {
                continue;
            }
            $grupos[$clave]['turnos'][] = [
                'id' => $t->id,
                'codigo' => $t->codigo_completo,
                'servicio' => $s->nombre ?? '',
                'prioritario' => $t->esPrioritario(),
                'transferido' => $t->servicio_id !== $t->servicio_origen_id,
                'desde' => $t->fecha_creacion->toIso8601String(),
            ];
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
            'cola_general' => $colaGeneral ? $this->colaGeneral($dia, $servicioIds, $nombre) : null,
        ];
    }

    /**
     * Pendientes de todos los servicios del asesor, prioritarios arriba (como en Fisiatría),
     * y el que «Llamar siguiente» tomaría ahora con la regla 5:1.
     *
     * @param  list<int>  $servicioIds
     * @param  callable(?int): string  $nombre
     * @return array{sugerido: array{id: int, codigo: string}|null, turnos: list<array<string, mixed>>, total: int}
     */
    private function colaGeneral(string $dia, array $servicioIds, callable $nombre): array
    {
        $pendientes = Turno::query()->delDia($dia)->whereIn('servicio_id', $servicioIds)->where('estado', EstadoTurno::Pendiente->value);
        $sugerido = $this->llamar->sugerir($servicioIds);

        return [
            'sugerido' => $sugerido === null ? null : ['id' => $sugerido->id, 'codigo' => $sugerido->codigo_completo],
            'total' => (clone $pendientes)->count(),
            'turnos' => (clone $pendientes)
                ->orderByDesc('prioridad')
                ->orderBy('orden_cola')
                ->orderBy('id')
                ->limit(self::MAX_COLA)
                ->get()
                ->map(fn (Turno $t) => [
                    'id' => $t->id,
                    'codigo' => $t->codigo_completo,
                    'servicio' => $nombre($t->servicio_id),
                    'prioritario' => $t->esPrioritario(),
                    'transferido' => $t->servicio_id !== $t->servicio_origen_id,
                    'desde' => $t->fecha_creacion->toIso8601String(),
                ])
                ->all(),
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
