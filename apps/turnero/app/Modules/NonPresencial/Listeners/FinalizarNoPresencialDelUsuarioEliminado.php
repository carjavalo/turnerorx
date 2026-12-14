<?php

namespace App\Modules\NonPresencial\Listeners;

use App\Modules\Auth\Events\UsuarioEliminado;
use App\Modules\NonPresencial\Actions\FinalizarSesionNoPresencial;

/**
 * Un usuario eliminado cierra su actividad no presencial abierta (sus actividades se
 * conservan para los reportes).
 */
final class FinalizarNoPresencialDelUsuarioEliminado
{
    public function __construct(private readonly FinalizarSesionNoPresencial $finalizar) {}

    public function handle(UsuarioEliminado $evento): void
    {
        $this->finalizar->siHay($evento->usuario->id);
    }
}
