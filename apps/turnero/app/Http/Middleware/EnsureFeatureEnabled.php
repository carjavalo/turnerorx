<?php

namespace App\Http\Middleware;

use App\Shared\Features\Feature;
use App\Shared\Features\FeatureFlags;
use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso en rutas: ->middleware('feature:transfer').
 * Si la sede no tiene activa la capacidad, la ruta responde 404 como si no existiera.
 */
final class EnsureFeatureEnabled
{
    public function __construct(private readonly FeatureFlags $flags) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $flag = Feature::tryFrom($feature)
            ?? throw new InvalidArgumentException("Bandera de sede desconocida: {$feature}.");

        abort_unless($this->flags->enabled($flag), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
