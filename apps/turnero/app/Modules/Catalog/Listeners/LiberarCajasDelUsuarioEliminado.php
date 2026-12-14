<?php

namespace App\Modules\Catalog\Listeners;

use App\Modules\Auth\Events\UsuarioEliminado;
use App\Modules\Catalog\Actions\LiberarCaja;

/**
 * Un usuario eliminado deja libres las cajas que tenía tomadas.
 */
final class LiberarCajasDelUsuarioEliminado
{
    public function __construct(private readonly LiberarCaja $liberar) {}

    public function handle(UsuarioEliminado $evento): void
    {
        $this->liberar->delAsesor($evento->usuario);
    }
}
