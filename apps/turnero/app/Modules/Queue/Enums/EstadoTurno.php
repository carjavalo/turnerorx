<?php

namespace App\Modules\Queue\Enums;

/**
 * Estados del turno (F0-03). Transiciones: pendiente -> llamado -> atendido | aplazado;
 * aplazado -> llamado; cualquiera sin atender -> cancelado.
 */
enum EstadoTurno: string
{
    case Pendiente = 'pendiente';
    case Llamado = 'llamado';
    case Atendido = 'atendido';
    case Aplazado = 'aplazado';
    case Cancelado = 'cancelado';
}
