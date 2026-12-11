<?php

namespace App\Modules\Queue\Services;

use App\Modules\Queue\Models\Turno;
use App\Modules\Queue\Models\TurnoHistorial;
use App\Shared\Contracts\UsoEnTurnos;

/**
 * Busca en turnos y en turno_historial: el reinicio de emergencia borra turnos del día,
 * pero su historial sigue apuntando al servicio, la caja y el asesor.
 */
final class UsoEnTurnosRegistrados implements UsoEnTurnos
{
    public function servicioTieneTurnos(int $servicioId): bool
    {
        $usa = fn (string $modelo): bool => $modelo::query()
            ->where(fn ($q) => $q->where('servicio_id', $servicioId)->orWhere('servicio_origen_id', $servicioId))
            ->exists();

        return $usa(Turno::class) || $usa(TurnoHistorial::class);
    }

    public function cajaTieneTurnos(int $cajaId): bool
    {
        return Turno::query()->where('caja_id', $cajaId)->exists()
            || TurnoHistorial::query()->where('caja_id', $cajaId)->exists();
    }

    public function usuarioTieneTurnos(int $usuarioId): bool
    {
        return Turno::query()->where('asesor_id', $usuarioId)->exists()
            || TurnoHistorial::query()->where('asesor_id', $usuarioId)->exists();
    }
}
