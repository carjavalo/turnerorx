<?php

namespace App\Http\Middleware;

use App\Http\Navigation\NavegacionPorRol;
use App\Modules\Auth\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Datos compartidos con todas las páginas Inertia (F2-01, F2-02).
 * Los feature flags se comparten en F3-02.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(private readonly NavegacionPorRol $navegacion) {}

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;

        return [
            ...parent::share($request),
            'sede' => [
                'codigo' => config('turnero.sede.codigo'),
                'nombre' => config('turnero.sede.nombre'),
            ],
            'auth' => [
                'usuario' => $user === null ? null : [
                    'id' => $user->id,
                    'nombre_completo' => $user->nombre_completo,
                    'nombre_usuario' => $user->nombre_usuario,
                    'rol' => $user->rol->value,
                ],
            ],
            'navegacion' => $user === null ? [] : $this->navegacion->para($user->rol, $request),
            // Aviso de una sola vez (p. ej. "Su sesión expiró por inactividad").
            // Las páginas de error (404 sin ruta) pueden llegar sin sesión iniciada.
            'aviso' => fn () => $request->hasSession() ? $request->session()->get('status') : null,
        ];
    }
}
