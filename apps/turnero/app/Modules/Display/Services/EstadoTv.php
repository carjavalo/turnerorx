<?php

namespace App\Modules\Display\Services;

use App\Modules\Catalog\Models\Servicio;
use App\Modules\Display\Models\ConfiguracionTv;
use App\Modules\Display\Models\Multimedia;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\LlamadoTurno;
use App\Modules\Queue\Models\Turno;
use App\Modules\Voice\Services\SecuenciaVoz;
use Illuminate\Support\Carbon;

/**
 * Lo que consulta la TV cada pocos segundos (F4-D01). Respuesta ligera y sin sesión.
 *
 * - `llamados`: los últimos 5 turnos llamados o atendidos hoy, el más reciente primero.
 * - `anuncios`: eventos de llamado posteriores a `desde`, en orden, con su secuencia de voz.
 *   Sin `desde` (la TV recién encendida) no devuelve anuncios: no repite los del día.
 * - `ultimo_id`: el id que la TV debe mandar en la próxima consulta (deduplicación, P-06).
 * - `pantalla`: barra de avisos y multimedia activa (F4-D03, F4-D04); la TV los aplica
 *   sin recargar cuando el administrador los cambia.
 *
 * Los servicios con `ocultar_turno` no salen en la TV.
 */
final class EstadoTv
{
    public const ULTIMOS = 5;

    /** Tope de anuncios por consulta: si la TV estuvo caída, no reproduce una hora de voz. */
    public const MAX_ANUNCIOS = 10;

    public function __construct(private readonly SecuenciaVoz $voz) {}

    /**
     * @return array<string, mixed>
     */
    public function para(?int $desde): array
    {
        $dia = Carbon::now()->toDateString();
        $ocultos = Servicio::query()->where('ocultar_turno', true)->pluck('id');
        $ultimoId = (int) LlamadoTurno::query()->where('fecha_operacion', $dia)->max('id');

        $llamados = Turno::query()
            ->with('caja:id,numero_caja')
            ->delDia($dia)
            ->whereIn('estado', [EstadoTurno::Llamado->value, EstadoTurno::Atendido->value])
            ->whereNotNull('fecha_llamado')
            ->whereNotIn('servicio_id', $ocultos)
            ->orderByDesc('fecha_llamado')
            ->orderByDesc('id')
            ->limit(self::ULTIMOS)
            ->get()
            ->map(fn (Turno $t) => [
                'id' => $t->id,
                'codigo' => $t->codigo_completo,
                'caja' => $t->caja?->numero_caja,
                'llamado_en' => $t->fecha_llamado?->toIso8601String(),
            ])
            ->all();

        $anuncios = $desde === null ? [] : LlamadoTurno::query()
            ->where('fecha_operacion', $dia)
            ->where('id', '>', $desde)
            ->whereNotIn('servicio_id', $ocultos)
            ->orderByDesc('id')
            ->limit(self::MAX_ANUNCIOS)
            ->get()
            ->reverse()
            ->map(function (LlamadoTurno $l) {
                [$codigo, $numero] = explode('-', $l->codigo, 2) + [1 => '0'];

                return [
                    'id' => $l->id,
                    'codigo' => $l->codigo,
                    'caja' => $l->numero_caja,
                    'tipo' => $l->tipo->value,
                    'audio' => $this->voz->anuncio($codigo, (int) $numero, $l->numero_caja),
                ];
            })
            ->values()
            ->all();

        return [
            'llamados' => $llamados,
            'anuncios' => $anuncios,
            'ultimo_id' => $ultimoId,
            'pantalla' => $this->pantalla(),
            'hora' => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * @return array{aviso: array{activo: bool, mensaje: string, velocidad: int}, multimedia: list<array{id: int, nombre: string, tipo: string, url: string, duracion: int}>}
     */
    private function pantalla(): array
    {
        $config = ConfiguracionTv::actual();

        return [
            'aviso' => [
                'activo' => $config->aviso_activo,
                'mensaje' => $config->aviso_mensaje,
                'velocidad' => $config->aviso_velocidad,
            ],
            'multimedia' => Multimedia::query()
                ->where('activo', true)
                ->orderBy('orden')
                ->orderBy('id')
                ->get()
                ->map(fn (Multimedia $m) => [
                    'id' => $m->id,
                    'nombre' => $m->nombre,
                    'tipo' => $m->tipo->value,
                    'url' => $m->url(),
                    'duracion' => $m->duracion,
                ])
                ->values()
                ->all(),
        ];
    }
}
