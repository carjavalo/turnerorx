<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Enums\EstadoCaja;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Services\OcupacionCajas;
use App\Shared\Database\Transaccion;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Carbon;

/**
 * El asesor toma una caja (F4-C04). Es exclusiva: si otro asesor la está usando se rechaza.
 * Un asesor solo tiene una caja: al tomar otra, suelta la anterior.
 * Con lockForUpdate, dos asesores que eligen la misma caja a la vez no pasan ambos.
 */
final class OcuparCaja
{
    public function __construct(private readonly OcupacionCajas $ocupacion) {}

    public function __invoke(User $asesor, Caja $caja, string $sessionId, ?string $ip): Caja
    {
        return Transaccion::conReintentos(function () use ($asesor, $caja, $sessionId, $ip): Caja {
            $caja = Caja::query()->with('asesorActivo')->lockForUpdate()->findOrFail($caja->id);

            if ($caja->estado !== EstadoCaja::Activa) {
                throw new BusinessRuleException("La caja {$caja->numero_caja} está inactiva.", 'caja_inactiva');
            }

            $ocupante = $this->ocupacion->ocupante($caja);

            if ($ocupante !== null && $ocupante->id !== $asesor->id) {
                throw new BusinessRuleException(
                    "La caja {$caja->numero_caja} la está usando {$ocupante->nombre_completo}. Elija otra.",
                    'caja_ocupada',
                );
            }

            Caja::query()
                ->where('asesor_activo_id', $asesor->id)
                ->whereKeyNot($caja->id)
                ->update(LiberarCaja::CAMPOS_LIBRE);

            $caja->forceFill([
                'asesor_activo_id' => $asesor->id,
                'session_id' => $sessionId,
                'fecha_asignacion' => Carbon::now(),
                'ip_asesor' => $ip,
            ])->save();

            return $caja;
        });
    }
}
