<?php

namespace App\Modules\Queue\Actions;

use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Carbon;

/**
 * Reglas comunes de las acciones del asesor (F4-Q06, F4-Q07).
 */
final class ReglasDeLlamado
{
    /**
     * Bloquea la caja del asesor: serializa sus acciones (dos clics seguidos no llaman dos turnos).
     */
    public static function bloquearCaja(Caja $caja): Caja
    {
        return Caja::query()->lockForUpdate()->findOrFail($caja->id);
    }

    /**
     * Bloquea los servicios (en orden de id) antes de tocar sus turnos (F6-01).
     *
     * Orden único en todas las acciones: caja → servicios → turnos. Así quien llama el
     * siguiente (que bloquea un rango de turnos pendientes) y quien atiende o aplaza (que
     * cambia el estado de un turno de ese rango) se esperan en el servicio en lugar de
     * cruzarse en el índice de turnos, que en MySQL terminaba en interbloqueo (1213).
     *
     * @param  array<int|null>  $servicioIds
     */
    public static function bloquearServicios(array $servicioIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $servicioIds))));
        sort($ids);
        if ($ids !== []) {
            Servicio::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get(['id']);
        }
    }

    /**
     * Turno que el asesor tiene llamado hoy y aún no atiende ni aplaza.
     */
    public static function turnoEnCurso(int $asesorId): ?Turno
    {
        return Turno::query()
            ->where('asesor_id', $asesorId)
            ->where('estado', EstadoTurno::Llamado->value)
            ->delDia(Carbon::now()->toDateString())
            ->first();
    }

    public static function exigirSinTurnoEnCurso(int $asesorId): void
    {
        $enCurso = self::turnoEnCurso($asesorId);

        if ($enCurso !== null) {
            throw new BusinessRuleException(
                "Primero atienda o aplace el turno {$enCurso->codigo_completo}.",
                'turno_en_curso',
            );
        }
    }

    /**
     * El turno debe estar llamado por este asesor (atender, aplazar).
     */
    public static function exigirTurnoPropioLlamado(Turno $turno, int $asesorId): void
    {
        if ($turno->estado !== EstadoTurno::Llamado || $turno->asesor_id !== $asesorId) {
            throw new BusinessRuleException(
                "El turno {$turno->codigo_completo} ya no está a su cargo.",
                'turno_no_disponible',
            );
        }
    }

    public static function segundosDesdeLlamado(Turno $turno): int
    {
        return $turno->fecha_llamado === null ? 0 : (int) abs(Carbon::now()->diffInSeconds($turno->fecha_llamado));
    }
}
