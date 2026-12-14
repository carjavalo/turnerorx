<?php

namespace App\Http\Middleware;

use App\Http\Navigation\NavegacionPorRol;
use App\Modules\Auth\Models\User;
use App\Shared\Features\FeatureFlags;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Datos compartidos con todas las páginas Inertia (F2-01, F2-02).
 * Incluye las banderas de la sede (F3-02): no son secretas y la UI oculta lo que esté apagado;
 * el backend igual las exige con el middleware `feature:` (la UI no es la protección).
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(
        private readonly NavegacionPorRol $navegacion,
        private readonly FeatureFlags $features,
    ) {}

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
            'features' => $this->features->all(),
            // Segundos entre consultas de cada pantalla (config/turnero.php, usePolling).
            'polling' => [
                'tv' => (int) config('turnero.polling.tv_seconds'),
                'movil' => (int) config('turnero.polling.movil_seconds'),
                'asesor' => (int) config('turnero.polling.asesor_seconds'),
            ],
            'navegacion' => $user === null ? [] : $this->navegacion->para($user->rol, $request),
            // Aviso de una sola vez (p. ej. "Su sesión expiró por inactividad").
            // Las páginas de error (404 sin ruta) pueden llegar sin sesión iniciada.
            'aviso' => fn () => $request->hasSession() ? $request->session()->get('status') : null,
        ];
    }
}
