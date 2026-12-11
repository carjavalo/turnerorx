<?php

namespace App\Modules\Auth\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\SesionUnica;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Login por nombre de usuario y contraseña con sesión única (F1-06, F1-07).
 */
final class IniciarSesion
{
    /**
     * Hash bcrypt de una clave aleatoria descartada. Se compara contra él cuando el usuario
     * no existe, para que la respuesta tarde lo mismo y no revele qué usuarios existen.
     */
    private const HASH_FICTICIO = '$2y$12$/Sf1uIue5cp09xuK1ZuHK.8yfx11v4SgXZB.uaiYmTtGPPvovaylq';

    public function __construct(
        private readonly StatefulGuard $guard,
        private readonly SesionUnica $sesionUnica,
    ) {}

    /**
     * @throws ValidationException si las credenciales no coinciden
     * @throws BusinessRuleException (session_active) si la cuenta está en uso en otro equipo
     */
    public function __invoke(string $nombreUsuario, string $password, Session $session, ?string $ip): User
    {
        $user = User::query()->where('nombre_usuario', $nombreUsuario)->first();
        $passwordValida = Hash::check($password, $user->password ?? self::HASH_FICTICIO);

        if ($user === null || ! $passwordValida) {
            throw ValidationException::withMessages([
                'nombre_usuario' => 'Usuario o contraseña incorrectos.',
            ]);
        }

        // Bloquea la fila del usuario: dos logins simultáneos de la misma cuenta no pueden
        // pasar los dos la verificación de sesión única.
        return DB::transaction(function () use ($user, $session, $ip): User {
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($this->sesionUnica->bloqueadaPorOtraSesion($user, $session->getId())) {
                throw new BusinessRuleException(
                    'Esta cuenta ya tiene una sesión activa en otro equipo. Solo se permite una sesión por usuario.',
                    'session_active',
                );
            }

            // login() ya emite un id de sesión nuevo (evita la fijación de sesión; el heredado no lo hacía).
            $this->guard->login($user);
            $this->sesionUnica->registrar($user, $session->getId(), $ip);

            return $user;
        });
    }
}
