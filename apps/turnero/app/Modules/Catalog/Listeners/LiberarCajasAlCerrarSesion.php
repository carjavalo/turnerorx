<?php

namespace App\Modules\Catalog\Listeners;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Actions\LiberarCaja;
use Illuminate\Auth\Events\Logout;

/**
 * Al cerrar la sesión registrada del asesor (salir o vencer por inactividad) se liberan sus
 * cajas (F0-04). Escucha Logout y no CurrentDeviceLogout: cerrar una sesión reemplazada no
 * debe soltar la caja que ya tomó la sesión nueva (ARCHITECTURE §5.2).
 */
final class LiberarCajasAlCerrarSesion
{
    public function __construct(private readonly LiberarCaja $liberar) {}

    public function handle(Logout $evento): void
    {
        if ($evento->user instanceof User) {
            $this->liberar->delAsesor($evento->user);
        }
    }
}
