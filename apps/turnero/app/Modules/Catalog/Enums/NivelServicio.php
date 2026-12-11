<?php

namespace App\Modules\Catalog\Enums;

/**
 * Solo hay dos niveles: un servicio puede agrupar subservicios, y un subservicio no
 * puede tener hijos (ARCHITECTURE §3, Catalog).
 */
enum NivelServicio: string
{
    case Servicio = 'servicio';
    case Subservicio = 'subservicio';
}
