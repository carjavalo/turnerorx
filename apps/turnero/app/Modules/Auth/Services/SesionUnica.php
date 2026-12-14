<?php

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Models\User;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;

/**
 * Regla de sesión única (F0-04, ARCHITECTURE §5.2):
 * - Un usuario solo puede tener una sesión viva a la vez.
 * - Una sesión está viva si tuvo actividad humana en los últimos N minutos
 *   (turnero.timeouts.session_minutes, 15 por defecto).
 * - Solo las acciones humanas renuevan la actividad; el polling no.
 *
 * A diferencia del heredado, no consulta la tabla sessions: funciona con cualquier
 * driver de sesión y decide solo con users.session_id y users.last_activity.
 */
final class SesionUnica
{
    public function __construct(private readonly Repository $config) {}

    /**
     * ¿Hay otra sesión viva de este usuario distinta de $sessionId?
     */
    public function bloqueadaPorOtraSesion(User $user, string $sessionId): bool
    {
        return $user->session_id !== null
            && $user->session_id !== $sessionId
            && ! $this->expirada($user);
    }

    public function expirada(User $user): bool
    {
        return $user->last_activity === null
            || $user->last_activity->lt(Carbon::now()->subMinutes($this->timeoutMinutes()));
    }

    public function registrar(User $user, string $sessionId, ?string $ip): void
    {
        $user->forceFill([
            'session_id' => $sessionId,
            'session_start' => Carbon::now(),
            'last_activity' => Carbon::now(),
            'last_ip' => $ip,
        ])->save();
    }

    public function renovar(User $user, ?string $ip): void
    {
        $user->forceFill([
            'last_activity' => Carbon::now(),
            'last_ip' => $ip,
        ])->save();
    }

    public function liberar(User $user): void
    {
        $user->forceFill([
            'session_id' => null,
            'session_start' => null,
            'last_activity' => null,
            'last_ip' => null,
        ])->save();
    }

    public function timeoutMinutes(): int
    {
        return (int) $this->config->get('turnero.timeouts.session_minutes', 15);
    }
}
