<?php

namespace App\Modules\Support\Enums;

/** Seguimiento de la solicitud (el heredado no tenía: solo la escribía en el log). */
enum EstadoSolicitud: string
{
    case Abierta = 'abierta';
    case EnProceso = 'en_proceso';
    case Resuelta = 'resuelta';
}
