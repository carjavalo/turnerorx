<?php

namespace App\Modules\Auth\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\SesionUnica;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Session\Session;

/**
 * Cierra la sesión de este equipo.
 *
 * - Si es la sesión registrada del usuario (logout manual o inactividad), la libera y
 *   el guard emite Illuminate\Auth\Events\Logout. Otros módulos (p. ej. Catalog para
 *   liberar cajas, F4-C04) escuchan ese evento en lugar de que Auth dependa de ellos.
 * - Si la cuenta ya está abierta en otro equipo (sesión reemplazada), solo cierra este
 *   equipo: emite CurrentDeviceLogout, no Logout, para no liberar lo que usa la sesión nueva.
 */
final class CerrarSesion
{
    public function __construct(
        private readonly SessionGuard $guard,
        private readonly SesionUnica $sesionUnica,
    ) {}

    public function __invoke(Session $session): void
    {
        $user = $this->guard->user();

        if ($user instanceof User && $user->session_id === $session->getId()) {
            $this->sesionUnica->liberar($user);
            $this->guard->logout();
        } else {
            $this->guard->logoutCurrentDevice();
        }

        $session->invalidate();
        $session->regenerateToken();
    }
}
