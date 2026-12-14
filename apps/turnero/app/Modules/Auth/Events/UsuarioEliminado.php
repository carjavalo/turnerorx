<?php

namespace App\Modules\Auth\Events;

use App\Modules\Auth\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un usuario pasó a la Papelera (ADR-13). Antes la base soltaba sus cajas y borraba sus
 * actividades por las llaves foráneas; con el borrado lógico eso lo hacen los módulos que
 * escuchan este evento, dentro de la misma transacción.
 */
final class UsuarioEliminado
{
    use Dispatchable;

    public function __construct(public readonly User $usuario) {}
}
