<?php

namespace App\Modules\Queue\Actions;

use App\Modules\Catalog\Models\Caja;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\Prioridad;
use App\Modules\Queue\Enums\TipoLlamado;
use App\Modules\Queue\Models\LlamadoTurno;
use App\Modules\Queue\Models\Turno;
use App\Modules\Queue\Scheduling\CandidatoTurno;
use App\Modules\Queue\Scheduling\PriorityScheduler;
use App\Shared\Database\Transaccion;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Carbon;

/**
 * Llama el siguiente turno de unos servicios (F4-Q06) con la regla 5:1.
 *
 * - El asesor no puede tener otro turno llamado sin atender o aplazar.
 * - Solo turnos pendientes del día (los aplazados se vuelven a llamar aparte).
 * - Los pendientes se bloquean (lockForUpdate): dos asesores a la vez no se llevan el mismo.
 * - Cada llamado deja un evento con id incremental para la TV (P-06).
 *
 * Los servicios ya vienen filtrados por quien llama (asignados al asesor, activos y que
 * no ocultan sus turnos).
 */
final class LlamarSiguiente
{
    public function __construct(private readonly PriorityScheduler $scheduler) {}

    /**
     * @param  list<int>  $servicioIds
     */
    public function __invoke(int $asesorId, Caja $caja, array $servicioIds): Turno
    {
        return Transaccion::conReintentos(function () use ($asesorId, $caja, $servicioIds): Turno {
            $caja = ReglasDeLlamado::bloquearCaja($caja);
            ReglasDeLlamado::bloquearServicios($servicioIds);
            ReglasDeLlamado::exigirSinTurnoEnCurso($asesorId);

            $turno = $this->elegir($servicioIds, bloquear: true)
                ?? throw new BusinessRuleException('No hay turnos en espera en estos servicios.', 'sin_turnos');
            $turno->update([
                'estado' => EstadoTurno::Llamado,
                'caja_id' => $caja->id,
                'asesor_id' => $asesorId,
                'fecha_llamado' => Carbon::now(),
            ]);
            LlamadoTurno::registrar($turno, $caja, TipoLlamado::Llamado);

            return $turno;
        });
    }

    /**
     * El turno que se llamaría ahora, sin llamarlo (vista previa de la cola general, F4-Q09).
     *
     * @param  list<int>  $servicioIds
     */
    public function sugerir(array $servicioIds): ?Turno
    {
        return $this->elegir($servicioIds, bloquear: false);
    }

    /**
     * @param  list<int>  $servicioIds
     */
    private function elegir(array $servicioIds, bool $bloquear): ?Turno
    {
        $dia = Carbon::now()->toDateString();
        $pendientes = Turno::query()
            ->delDia($dia)
            ->whereIn('servicio_id', $servicioIds)
            ->where('estado', EstadoTurno::Pendiente->value)
            ->when($bloquear, fn ($q) => $q->lockForUpdate())
            ->get()
            ->keyBy('id');

        $elegido = $this->scheduler->elegir(
            $pendientes->map(fn (Turno $t) => new CandidatoTurno($t->id, $t->orden_cola, $t->esPrioritario()))->values()->all(),
            $this->normalesDesdeUltimoPrioritario($dia, $servicioIds),
        );

        return $elegido === null ? null : $pendientes[$elegido->id];
    }

    /**
     * Normales llamados o atendidos hoy en estos servicios después del último prioritario
     * (todos si aún no se llama ninguno). Es el contador de la regla 5:1.
     *
     * @param  list<int>  $servicioIds
     */
    private function normalesDesdeUltimoPrioritario(string $dia, array $servicioIds): int
    {
        $llamados = fn () => Turno::query()
            ->delDia($dia)
            ->whereIn('servicio_id', $servicioIds)
            ->whereIn('estado', [EstadoTurno::Llamado->value, EstadoTurno::Atendido->value]);

        $ultimoPrioritario = $llamados()->where('prioridad', '>=', Prioridad::UMBRAL_PRIORITARIA)->max('fecha_llamado');

        return $llamados()
            ->where('prioridad', '<', Prioridad::UMBRAL_PRIORITARIA)
            ->when($ultimoPrioritario !== null, fn ($q) => $q->where('fecha_llamado', '>', $ultimoPrioritario))
            ->count();
    }
}
