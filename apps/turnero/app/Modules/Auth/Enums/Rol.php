<?php

namespace App\Modules\Auth\Enums;

/**
 * Roles del turnero. Los valores coinciden con el enum heredado de la columna users.rol.
 */
enum Rol: string
{
    case Administrador = 'Administrador';
    case Asesor = 'Asesor';
}
