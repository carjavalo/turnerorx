<?php

namespace App\Providers;

use App\Modules\Auth\Events\UsuarioEliminado;
use App\Modules\Catalog\Listeners\LiberarCajasAlCerrarSesion;
use App\Modules\Catalog\Listeners\LiberarCajasDelUsuarioEliminado;
use App\Modules\NonPresencial\Listeners\FinalizarNoPresencialAlCerrarSesion;
use App\Modules\NonPresencial\Listeners\FinalizarNoPresencialDelUsuarioEliminado;
use App\Modules\Queue\Services\UsoEnTurnosRegistrados;
use App\Shared\Contracts\UsoEnTurnos;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Catalog y Auth preguntan si algo tiene turnos sin depender de Queue (F4-Q01).
        $this->app->bind(UsoEnTurnos::class, UsoEnTurnosRegistrados::class);

        // Las acciones de Auth reciben el guard web por inyección en lugar de usar la fachada.
        $this->app->bind(SessionGuard::class, function ($app): SessionGuard {
            $guard = $app->make(AuthFactory::class)->guard('web');

            if (! $guard instanceof SessionGuard) {
                throw new LogicException('El guard web debe ser de sesión.');
            }

            return $guard;
        });

        $this->app->bind(StatefulGuard::class, SessionGuard::class);
    }

    /**
     * Errores que se muestran con la página Error de Inertia en lugar del HTML de Laravel.
     * El 503 no está: sin base de datos se usa la vista estática errors.database (F1-03),
     * porque los datos compartidos de Inertia consultan al usuario.
     */
    private const ERRORES_CON_PAGINA = [403, 404, 429, 500];

    public function boot(): void
    {
        // Al cerrar la sesión del asesor se liberan sus cajas (F4-C04).
        Event::listen(Logout::class, LiberarCajasAlCerrarSesion::class);
        Event::listen(Logout::class, FinalizarNoPresencialAlCerrarSesion::class);
        Event::listen(UsuarioEliminado::class, LiberarCajasDelUsuarioEliminado::class);
        Event::listen(UsuarioEliminado::class, FinalizarNoPresencialDelUsuarioEliminado::class);

        Inertia::handleExceptionsUsing(function (ExceptionResponse $respuesta): ExceptionResponse|RedirectResponse|null {
            $estado = $respuesta->statusCode();

            // El contrato JSON (F1-03) ya respondió a los clientes de API.
            if ($respuesta->response instanceof JsonResponse) {
                return null;
            }

            // Token CSRF vencido en un formulario Inertia abierto mucho tiempo: volver con un aviso.
            if ($estado === 419 && $respuesta->request->hasHeader('X-Inertia')) {
                return back()->with('status', 'La página estuvo abierta mucho tiempo. Intente de nuevo.');
            }

            // En depuración el 500 conserva la traza de Laravel.
            if (! in_array($estado, self::ERRORES_CON_PAGINA, true)
                || ($estado === 500 && config('app.debug'))) {
                return null;
            }

            return $respuesta->render('Error', ['estado' => $estado])->withSharedData();
        });
    }
}
