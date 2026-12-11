<?php

namespace App\Modules\Auth\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\SesionUnica;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Login por nombre de usuario y contraseña con sesión única (F1-06, F1-07).
 */
final class IniciarSesion
{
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

        if ($user === null || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'nombre_usuario' => 'Usuario o contraseña incorrectos.',
            ]);
        }

        if ($this->sesionUnica->bloqueadaPorOtraSesion($user, $session->getId())) {
            throw new BusinessRuleException(
                'Esta cuenta ya tiene una sesión activa en otro equipo. Solo se permite una sesión por usuario.',
                'session_active',
            );
        }

        $this->guard->login($user);
        // Nuevo identificador tras autenticar: evita la fijación de sesión (el heredado no lo hacía).
        $session->regenerate();

        $this->sesionUnica->registrar($user, $session->getId(), $ip);

        return $user;
    }
}
