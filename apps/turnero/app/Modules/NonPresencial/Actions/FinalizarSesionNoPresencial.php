<?php

namespace App\Modules\NonPresencial\Actions;

use App\Modules\NonPresencial\Models\SesionNoPresencial;
use App\Shared\Database\Transaccion;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Carbon;

/**
 * El asesor vuelve a la ventanilla (F4-N01): cierra la sesión con su duración en segundos y,
 * si era un correo, cuánto pasó desde que llegó a la bandeja hasta que quedó atendido.
 */
final class FinalizarSesionNoPresencial
{
    public function __invoke(int $asesorId): SesionNoPresencial
    {
        return $this->siHay($asesorId)
            ?? throw new BusinessRuleException('No tiene una actividad no presencial en curso.', 'sin_no_presencial');
    }

    /**
     * Cierra la sesión abierta si la hay (al cerrar sesión o soltar la caja).
     */
    public function siHay(int $asesorId): ?SesionNoPresencial
    {
        return Transaccion::conReintentos(function () use ($asesorId): ?SesionNoPresencial {
            $sesion = SesionNoPresencial::query()->abiertas()->where('user_id', $asesorId)->lockForUpdate()->first();
            if ($sesion === null) {
                return null;
            }
            $fin = Carbon::now();
            $sesion->update([
                'fin' => $fin,
                'duracion_segundos' => max(0, (int) $sesion->inicio->diffInSeconds($fin)),
                'resolucion_segundos' => SesionNoPresencial::desdeLaLlegada($sesion->fecha_recepcion_correo, $fin),
            ]);

            return $sesion;
        });
    }
}
