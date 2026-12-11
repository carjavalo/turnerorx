<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Datos compartidos con todas las páginas Inertia (F2-01).
 * El usuario autenticado y la navegación por rol llegan en F2-02; los feature flags en F3-02.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'sede' => [
                'codigo' => config('turnero.sede.codigo'),
                'nombre' => config('turnero.sede.nombre'),
            ],
        ];
    }
}
