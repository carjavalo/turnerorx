<?php

namespace App\Modules\Queue\Enums;

/**
 * Qué turnos de hoy borra el reinicio de emergencia (F4-A02), como `emergencyTurnos`.
 */
enum AlcanceReinicio: string
{
    /** Los que aún esperan: pendientes y aplazados. */
    case Pendientes = 'pendientes';

    /** Todos los de hoy, también los llamados y atendidos. */
    case Todos = 'todos';

    /** Todos los de hoy de un servicio. */
    case Servicio = 'servicio';
}
