<?php

namespace App\Modules\Auth\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\SesionUnica;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Un administrador cierra la sesión de otra persona (F4-A01), como `cleanUserSession` y
 * `cleanAllSessions` del heredado.
 *
 * Borra la sesión registrada: en su siguiente petición, ese equipo sale con
 * `session_replaced`. Emite Logout para que, sin esperar esa petición, los módulos que
 * escuchan suelten lo que tenía tomado (caja, canal no presencial).
 */
final class CerrarSesionDeUsuario
{
    public function __construct(
        private readonly SesionUnica $sesionUnica,
        private readonly Dispatcher $eventos,
    ) {}

    public function __invoke(User $usuario, User $administrador): void
    {
        if ($usuario->is($administrador)) {
            throw new BusinessRuleException('Su propia sesión se cierra con «Cerrar sesión».', 'sesion_propia');
        }

        $this->sesionUnica->liberar($usuario);
        $this->eventos->dispatch(new Logout('web', $usuario));
    }
}
