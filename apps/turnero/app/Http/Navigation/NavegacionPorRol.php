<?php

namespace App\Http\Navigation;

use App\Modules\Auth\Enums\Rol;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Menú de cada rol (F2-02). Cada módulo agrega aquí su entrada cuando registra la ruta;
 * las que todavía no existen se omiten, así el menú nunca muestra enlaces rotos.
 */
final class NavegacionPorRol
{
    /**
     * Entradas por rol: nombre de ruta => [título, icono].
     *
     * @var array<string, array<string, array{0: string, 1: string}>>
     */
    private const MENU = [
        'Administrador' => [
            'admin.inicio' => ['Panel', 'panel'],
            'admin.turnos.index' => ['Turnos de hoy', 'ticket'],
            'admin.servicios.index' => ['Servicios', 'servicios'],
            'admin.cajas.index' => ['Cajas', 'cajas'],
            'admin.usuarios.index' => ['Usuarios', 'usuarios'],
            'admin.tv.edit' => ['Pantalla TV', 'tv'],
            'admin.voz.index' => ['Voz', 'voz'],
            'admin.no-presencial.index' => ['No presencial', 'bandeja'],
            'admin.reportes.index' => ['Reportes', 'reportes'],
            'admin.sesiones.index' => ['Sesiones', 'llave'],
            'admin.soporte.index' => ['Soporte', 'soporte'],
        ],
        'Asesor' => [
            'asesor.inicio' => ['Estación', 'estacion'],
            'asesor.historial' => ['Historial', 'reportes'],
            'asesor.no-presencial.index' => ['No presencial', 'bandeja'],
        ],
    ];

    /**
     * @return list<array{titulo: string, url: string, icono: string, activo: bool}>
     */
    public function para(Rol $rol, Request $request): array
    {
        $items = [];

        foreach (self::MENU[$rol->value] as $ruta => [$titulo, $icono]) {
            if (! Route::has($ruta)) {
                continue;
            }

            $items[] = [
                'titulo' => $titulo,
                'url' => route($ruta),
                'icono' => $icono,
                'activo' => $request->routeIs($ruta, $ruta.'.*', str_replace('.index', '.*', $ruta)),
            ];
        }

        return $items;
    }
}
