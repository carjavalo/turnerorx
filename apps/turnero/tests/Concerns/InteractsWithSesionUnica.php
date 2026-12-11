<?php

namespace Tests\Concerns;

use App\Modules\Auth\Models\User;
use Illuminate\Support\Str;

/**
 * El cliente de pruebas de Laravel no guarda cookies entre peticiones, así que cada
 * petición tendría un id de sesión nuevo. Estos helpers fijan un id y lo envían como
 * cookie, igual que haría el navegador.
 */
trait InteractsWithSesionUnica
{
    /**
     * Autentica al usuario con una sesión registrada como su sesión única.
     */
    protected function conSesionUnica(User $user): static
    {
        $sessionId = Str::random(40);

        $user->forceFill([
            'session_id' => $sessionId,
            'session_start' => now(),
            'last_activity' => now(),
            'last_ip' => '127.0.0.1',
        ])->save();

        return $this->actingAs($user)->conCookieDeSesion($sessionId);
    }

    protected function conCookieDeSesion(string $sessionId): static
    {
        // Las peticiones JSON de prueba solo envían cookies con withCredentials().
        return $this->withCredentials()->withCookie((string) config('session.cookie'), $sessionId);
    }

    /**
     * Id de la sesión que quedó en el almacén tras la última petición.
     */
    protected function idSesionActual(): string
    {
        return $this->app['session.store']->getId();
    }
}
