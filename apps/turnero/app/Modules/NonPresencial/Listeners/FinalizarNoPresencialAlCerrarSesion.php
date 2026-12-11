<?php

namespace App\Modules\NonPresencial\Listeners;

use App\Modules\Auth\Models\User;
use App\Modules\NonPresencial\Actions\FinalizarSesionNoPresencial;
use Illuminate\Auth\Events\Logout;

/**
 * Al cerrar sesión (o vencer por inactividad) se cierra la actividad no presencial abierta,
 * para que no siga sumando tiempo. El heredado la dejaba abierta.
 */
final class FinalizarNoPresencialAlCerrarSesion
{
    public function __construct(private readonly FinalizarSesionNoPresencial $finalizar) {}

    public function handle(Logout $evento): void
    {
        if ($evento->user instanceof User) {
            $this->finalizar->siHay($evento->user->id);
        }
    }
}
