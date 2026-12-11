<?php

namespace App\Modules\Queue\Enums;

/**
 * Qué originó una fila de turno_historial (columna tipo_backup del heredado).
 */
enum TipoRegistro: string
{
    case Creacion = 'creacion';
    case Actualizacion = 'actualizacion';
    case Eliminacion = 'eliminacion';
}
