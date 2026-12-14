<?php

namespace App\Modules\NonPresencial\Services;

use App\Modules\NonPresencial\Models\SesionNoPresencial;
use Illuminate\Support\Carbon;

/**
 * Lo que ve el asesor en el canal no presencial y lo que ve el administrador del día.
 */
final class EstadoNoPresencial
{
    public const HISTORIAL_ASESOR = 15;

    /**
     * @return array{actual: array<string, mixed>|null, hoy: list<array<string, mixed>>, total_segundos: int}
     */
    public function delAsesor(int $asesorId): array
    {
        $hoy = SesionNoPresencial::query()
            ->where('user_id', $asesorId)
            ->where('inicio', '>=', Carbon::today())
            ->whereNotNull('fin')
            ->latest('inicio')
            ->get();

        return [
            'actual' => SesionNoPresencial::abiertaDe($asesorId)?->resumen(),
            'hoy' => $hoy->take(self::HISTORIAL_ASESOR)->map(fn (SesionNoPresencial $s) => $s->resumen())->values()->all(),
            'total_segundos' => (int) $hoy->sum('duracion_segundos'),
        ];
    }

    /**
     * Quién está fuera de la ventanilla ahora y lo registrado hoy (vista del administrador).
     *
     * @return array<string, mixed>
     */
    public function delDia(): array
    {
        $sesiones = SesionNoPresencial::query()
            ->with('asesor:id,nombre_completo')
            ->where(fn ($q) => $q->where('inicio', '>=', Carbon::today())->orWhereNull('fin'))
            ->latest('inicio')
            ->get();
        $fila = fn (SesionNoPresencial $s): array => [...$s->resumen(), 'asesor' => $s->asesor->nombre_completo];
        $terminadas = $sesiones->whereNotNull('fin');
        $correos = $terminadas->whereNotNull('gmail_message_id');
        $promedio = fn (string $campo): ?int => ($v = $correos->pluck($campo)->filter(fn ($x) => $x !== null))->isEmpty() ? null : (int) round($v->avg());

        return [
            'activas' => $sesiones->whereNull('fin')->map($fila)->values()->all(),
            'terminadas' => $terminadas->map($fila)->values()->all(),
            'cifras' => [
                'sesiones' => $terminadas->count(),
                'correos' => $correos->count(),
                // Promedios de los correos atendidos hoy: en la bandeja, en atención y en total.
                'correo_espera' => $promedio('espera_segundos'),
                'correo_atencion' => $promedio('duracion_segundos'),
                'correo_resolucion' => $promedio('resolucion_segundos'),
                'total_segundos' => (int) $terminadas->sum('duracion_segundos'),
                'asesores' => $terminadas->pluck('user_id')->unique()->count(),
            ],
        ];
    }

    /**
     * Marca cada correo de la bandeja: libre, en atención (por quién) o ya atendido.
     *
     * @param  list<array<string, mixed>>  $correos
     * @return list<array<string, mixed>>
     */
    public function marcarCorreos(array $correos, int $asesorId): array
    {
        $tomados = SesionNoPresencial::query()
            ->with('asesor:id,nombre_completo')
            ->whereIn('gmail_message_id', array_column($correos, 'id'))
            ->get()
            ->keyBy('gmail_message_id');

        return array_map(function (array $c) use ($tomados, $asesorId): array {
            $s = $tomados[$c['id']] ?? null;

            return [
                ...$c,
                'estado' => $s === null ? 'disponible' : ($s->fin === null ? 'en_atencion' : 'atendido'),
                'asesor' => $s?->asesor->nombre_completo,
                'mio' => $s !== null && $s->user_id === $asesorId,
                'atendido_el' => $s?->fin?->toIso8601String(),
            ];
        }, $correos);
    }
}
