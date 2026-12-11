<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;

/**
 * Deja libre una caja (F4-C04): la suelta el asesor, la libera un administrador o se
 * cierra la sesión del asesor (LiberarCajasAlCerrarSesion).
 */
final class LiberarCaja
{
    public const CAMPOS_LIBRE = [
        'asesor_activo_id' => null,
        'session_id' => null,
        'fecha_asignacion' => null,
        'ip_asesor' => null,
    ];

    public function __invoke(Caja $caja): void
    {
        $caja->forceFill(self::CAMPOS_LIBRE)->save();
    }

    /**
     * Suelta todas las cajas que tenga tomadas este asesor.
     */
    public function delAsesor(User $asesor): int
    {
        return Caja::query()->where('asesor_activo_id', $asesor->id)->update(self::CAMPOS_LIBRE);
    }
}
