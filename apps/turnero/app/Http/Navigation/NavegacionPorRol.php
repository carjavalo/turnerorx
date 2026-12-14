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
     * Entradas por rol: nombre de ruta => [título, icono, grupo, descripción]. El grupo
     * agrupa entradas seguidas bajo un rótulo en el menú lateral; la descripción es la
     * ayuda corta que se ve al pasar el puntero (y la lee el lector de pantalla).
     *
     * @var array<string, array<string, array{0: string, 1: string, 2: string, 3: string}>>
     */
    private const MENU = [
        'Administrador' => [
            'admin.inicio' => ['Panel', 'panel', 'Hoy', 'Cifras y cajas en vivo'],
            'admin.turnos.index' => ['Turnos de hoy', 'ticket', 'Hoy', 'Todos los turnos sacados hoy'],
            'admin.servicios.index' => ['Servicios', 'servicios', 'Configuración', 'Qué se atiende y con qué código'],
            'admin.cajas.index' => ['Cajas', 'cajas', 'Configuración', 'Ventanillas y quién las ocupa'],
            'admin.usuarios.index' => ['Usuarios', 'usuarios', 'Configuración', 'Asesores y administradores'],
            'admin.tv.edit' => ['Pantalla TV', 'tv', 'Configuración', 'Lo que ve la sala de espera'],
            'admin.voz.index' => ['Voz', 'voz', 'Configuración', 'Audios del llamado'],
            'admin.papelera.index' => ['Papelera', 'papelera', 'Configuración', 'Lo eliminado, para restaurarlo'],
            'admin.no-presencial.index' => ['No presencial', 'bandeja', 'Canales', 'Correo y atención fuera de la ventanilla'],
            'admin.reportes.index' => ['Reportes', 'reportes', 'Análisis', 'Métricas por periodo y descargas'],
            'admin.sesiones.index' => ['Sesiones', 'llave', 'Análisis', 'Quién está conectado'],
            'admin.soporte.index' => ['Soporte', 'soporte', 'Ayuda', 'Reportar un problema o pedir una mejora'],
        ],
        'Asesor' => [
            'asesor.inicio' => ['Estación', 'estacion', 'Atención', 'Llamar y atender turnos'],
            'asesor.historial' => ['Historial', 'reportes', 'Atención', 'Lo que atendió hoy'],
            'asesor.no-presencial.index' => ['No presencial', 'bandeja', 'Atención', 'Correo y actividades fuera de la ventanilla'],
        ],
    ];

    /**
     * @return list<array{titulo: string, url: string, icono: string, grupo: string, descripcion: string, activo: bool}>
     */
    public function para(Rol $rol, Request $request): array
    {
        $items = [];

        foreach (self::MENU[$rol->value] as $ruta => [$titulo, $icono, $grupo, $descripcion]) {
            if (! Route::has($ruta)) {
                continue;
            }

            $items[] = [
                'titulo' => $titulo,
                'url' => route($ruta),
                'icono' => $icono,
                'grupo' => $grupo,
                'descripcion' => $descripcion,
                'activo' => $request->routeIs($ruta, $ruta.'.*', str_replace('.index', '.*', $ruta)),
            ];
        }

        return $items;
    }
}
