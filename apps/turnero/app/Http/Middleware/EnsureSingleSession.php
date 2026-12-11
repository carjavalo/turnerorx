<?php

namespace App\Http\Middleware;

use App\Modules\Auth\Actions\CerrarSesion;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\SesionUnica;
use App\Shared\Http\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sesión única y expiración por inactividad (F1-07, F0-04).
 *
 * Uso: ->middleware('sesion.unica') en acciones humanas (renuevan la actividad) y
 * ->middleware('sesion.unica:polling') en consultas automáticas (no la renuevan).
 *
 * Cierra la sesión actual si la cuenta se abrió en otro equipo (o un administrador la
 * cerró) o si pasaron más minutos sin actividad que turnero.timeouts.session_minutes.
 */
final class EnsureSingleSession
{
    public function __construct(
        private readonly SesionUnica $sesionUnica,
        private readonly CerrarSesion $cerrarSesion,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $modo = 'actividad'): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if ($user->session_id !== $request->session()->getId()) {
            return $this->cerrar(
                $request,
                'session_replaced',
                'Su sesión se cerró porque la cuenta se abrió en otro equipo o fue cerrada por un administrador.',
            );
        }

        if ($this->sesionUnica->expirada($user)) {
            return $this->cerrar($request, 'session_timeout', 'Su sesión expiró por inactividad.');
        }

        if ($modo !== 'polling') {
            $this->sesionUnica->renovar($user, $request->ip());
        }

        return $next($request);
    }

    private function cerrar(Request $request, string $code, string $message): Response
    {
        ($this->cerrarSesion)($request->session());

        if (ApiResponse::esperada($request)) {
            return ApiResponse::error($message, Response::HTTP_UNAUTHORIZED, $code);
        }

        return redirect()->route('login')->with('status', $message);
    }
}
