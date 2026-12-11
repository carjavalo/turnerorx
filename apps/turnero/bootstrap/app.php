<?php

use App\Http\Exceptions\ApiExceptionRenderer;
use App\Http\Exceptions\DatabaseUnavailable;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureSingleSession;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [HandleInertiaRequests::class]);

        $middleware->alias([
            'feature' => EnsureFeatureEnabled::class,
            'sesion.unica' => EnsureSingleSession::class,
            'rol' => EnsureUserHasRole::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('inicio'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Las reglas de negocio no son fallos del sistema: no van al log.
        $exceptions->dontReport(BusinessRuleException::class);

        $exceptions->render(function (Throwable $e, Request $request) {
            $wantsJson = ApiExceptionRenderer::shouldRender($request);
            $renderer = new ApiExceptionRenderer((bool) config('app.debug'));

            if ((new DatabaseUnavailable)->matches($e)) {
                return $wantsJson ? $renderer->http(503) : response()->view('errors.database', [], 503);
            }

            if ($wantsJson) {
                return $renderer->render($e);
            }

            // En páginas (e Inertia) una regla de negocio vuelve al formulario como error del campo `code`.
            // En un GET no hay formulario al que volver (y back() podría apuntar a la misma URL): va al inicio.
            if ($e instanceof BusinessRuleException) {
                $destino = $request->isMethod('GET') ? redirect()->route('inicio') : back();

                return $destino
                    ->withErrors([$e->errorCode => $e->getMessage()])
                    ->withInput($request->except('password', 'password_confirmation'));
            }

            return null;
        });
    })->create();
