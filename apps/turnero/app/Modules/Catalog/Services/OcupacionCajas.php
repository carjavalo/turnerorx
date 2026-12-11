<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\SesionUnica;
use App\Modules\Catalog\Models\Caja;

/**
 * Regla de ocupación de cajas (F0-04, F4-C04): una caja está en uso mientras siga viva la
 * sesión del asesor que la tomó, es decir, si su session_id coincide con users.session_id
 * y esa sesión no venció por inactividad (15 min, solo acciones humanas renuevan).
 *
 * El heredado guardaba un tiempo propio para la caja (15 min) y otro para la limpieza
 * (30 min); aquí hay uno solo y no hace falta limpiar: una ocupación vencida simplemente
 * deja de contar y la caja vuelve a estar libre.
 */
final class OcupacionCajas
{
    public function __construct(private readonly SesionUnica $sesionUnica) {}

    /**
     * Asesor que está usando la caja ahora, o null si está libre.
     */
    public function ocupante(Caja $caja): ?User
    {
        if ($caja->asesor_activo_id === null || $caja->session_id === null) {
            return null;
        }

        $asesor = $caja->asesorActivo;

        if ($asesor === null
            || $asesor->session_id !== $caja->session_id
            || $this->sesionUnica->expirada($asesor)) {
            return null;
        }

        return $asesor;
    }

    /**
     * Caja que tiene tomada esta sesión del asesor (la que usará para llamar turnos).
     */
    public function cajaDe(User $asesor, string $sessionId): ?Caja
    {
        return Caja::query()
            ->where('asesor_activo_id', $asesor->id)
            ->where('session_id', $sessionId)
            ->first();
    }
}
