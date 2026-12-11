<?php

namespace App\Modules\Auth\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\SesionUnica;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;

/**
 * Cierra la sesión y libera el registro de sesión única.
 * El guard emite Illuminate\Auth\Events\Logout: otros módulos (p. ej. Catalog para
 * liberar cajas, F4-C04) escuchan ese evento en lugar de que Auth dependa de ellos.
 */
final class CerrarSesion
{
    public function __construct(
        private readonly StatefulGuard $guard,
        private readonly SesionUnica $sesionUnica,
    ) {}

    public function __invoke(Session $session): void
    {
        $user = $this->guard->user();

        if ($user instanceof User && $user->session_id === $session->getId()) {
            $this->sesionUnica->liberar($user);
        }

        $this->guard->logout();
        $session->invalidate();
        $session->regenerateToken();
    }
}
