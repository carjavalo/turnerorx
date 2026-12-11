<?php

use App\Http\Exceptions\ApiExceptionRenderer;
use App\Http\Exceptions\DatabaseUnavailable;
use App\Http\Middleware\EnsureFeatureEnabled;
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
        $middleware->alias([
            'feature' => EnsureFeatureEnabled::class,
        ]);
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

            return $wantsJson ? $renderer->render($e) : null;
        });
    })->create();
