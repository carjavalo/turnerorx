<?php

namespace App\Modules\Queue\Enums;

enum TipoLlamado: string
{
    case Llamado = 'llamado';
    case VolverALlamar = 'volver_a_llamar';
    case Rellamado = 'rellamado';
}
