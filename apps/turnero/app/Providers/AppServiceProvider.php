<?php

namespace App\Providers;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\ServiceProvider;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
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

    public function boot(): void
    {
        //
    }
}
