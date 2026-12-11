<?php

namespace App\Modules\Support\Enums;

/** Tipos del formulario heredado. */
enum TipoSolicitud: string
{
    case Error = 'error';
    case Mejora = 'mejora';
    case NuevaFuncionalidad = 'nueva_funcionalidad';
    case Otro = 'otro';
}
