<?php

namespace App\Modules\Support\Enums;

/** Prioridades del formulario heredado. */
enum PrioridadSolicitud: string
{
    case Baja = 'baja';
    case Media = 'media';
    case Alta = 'alta';
    case Critica = 'critica';
}
