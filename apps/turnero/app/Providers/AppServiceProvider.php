<?php

namespace App\Providers;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\ServiceProvider;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Las acciones de Auth reciben el guard web por inyección en lugar de usar la fachada.
        $this->app->bind(StatefulGuard::class, function ($app): StatefulGuard {
            $guard = $app->make(AuthFactory::class)->guard('web');

            if (! $guard instanceof StatefulGuard) {
                throw new LogicException('El guard web debe ser de sesión.');
            }

            return $guard;
        });
    }

    public function boot(): void
    {
        //
    }
}
