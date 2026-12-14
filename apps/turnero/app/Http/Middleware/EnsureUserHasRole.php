<?php

namespace App\Http\Middleware;

use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Models\User;
use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autorización por rol (F1-08). Uso: ->middleware('rol:Administrador') o 'rol:Asesor'.
 * Debe ir después de 'auth'. Un usuario con otro rol recibe 403.
 */
final class EnsureUserHasRole
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $rol): Response
    {
        $requerido = Rol::tryFrom($rol)
            ?? throw new InvalidArgumentException("Rol desconocido: {$rol}.");

        $user = $request->user();

        abort_unless($user instanceof User && $user->tieneRol($requerido), Response::HTTP_FORBIDDEN);

        return $next($request);
    }
}
