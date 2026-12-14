<?php

namespace App\Modules\Queue\Actions;

use App\Modules\Queue\Enums\AlcanceReinicio;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reinicio de emergencia de los turnos de hoy (F4-A02).
 *
 * Como el heredado, saca los turnos de la cola y conserva turno_historial; además cada
 * uno deja en el historial quién reinició y con qué alcance. Pasan a la Papelera (ADR-13),
 * uno por uno (no con un UPDATE masivo) para que el observador registre cada uno.
 *
 * La numeración sigue el máximo de los turnos vigentes: si se eliminan todos los de un
 * servicio, vuelve a empezar en 1, como en el heredado.
 */
final class ReiniciarTurnosDelDia
{
    /**
     * @return int cuántos turnos se borraron
     */
    public function __invoke(AlcanceReinicio $alcance, ?int $servicioId, int $administradorId): int
    {
        return DB::transaction(function () use ($alcance, $servicioId, $administradorId): int {
            $borrados = 0;

            self::consulta($alcance, $servicioId)->lockForUpdate()->get()->each(function (Turno $turno) use ($alcance, $administradorId, &$borrados): void {
                $turno->contextoHistorial = ['reinicio' => ['alcance' => $alcance->value, 'administrador_id' => $administradorId]];
                $turno->delete();
                $borrados++;
            });

            return $borrados;
        });
    }

    /**
     * Cuántos turnos borraría (para avisar antes de confirmar).
     */
    public function cuantos(AlcanceReinicio $alcance, ?int $servicioId): int
    {
        return self::consulta($alcance, $servicioId)->count();
    }

    /**
     * @return Builder<Turno>
     */
    private static function consulta(AlcanceReinicio $alcance, ?int $servicioId): Builder
    {
        return Turno::query()
            ->delDia(Carbon::today()->toDateString())
            ->when($alcance === AlcanceReinicio::Pendientes, fn (Builder $q) => $q->whereIn('estado', [EstadoTurno::Pendiente, EstadoTurno::Aplazado]))
            ->when($alcance === AlcanceReinicio::Servicio, fn (Builder $q) => $q->where('servicio_id', $servicioId));
    }
}
