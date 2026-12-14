<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /** Intentos fallidos permitidos por usuario e IP antes de esperar (el heredado no limitaba). */
    public const MAX_INTENTOS = 5;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'nombre_usuario' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombre_usuario' => 'usuario',
            'password' => 'contraseña',
        ];
    }

    public function asegurarSinBloqueo(): void
    {
        if (! RateLimiter::tooManyAttempts($this->claveLimite(), self::MAX_INTENTOS)) {
            return;
        }

        event(new Lockout($this));

        throw ValidationException::withMessages([
            'nombre_usuario' => 'Demasiados intentos. Intente de nuevo en '.RateLimiter::availableIn($this->claveLimite()).' segundos.',
        ]);
    }

    public function registrarIntentoFallido(): void
    {
        RateLimiter::hit($this->claveLimite());
    }

    public function limpiarIntentos(): void
    {
        RateLimiter::clear($this->claveLimite());
    }

    private function claveLimite(): string
    {
        return Str::transliterate(Str::lower($this->string('nombre_usuario')->toString())).'|'.$this->ip();
    }
}
