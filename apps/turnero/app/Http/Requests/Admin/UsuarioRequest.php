<?php

namespace App\Http\Requests\Admin;

use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Models\User;
use App\Shared\Validation\UnicoConPapelera;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UsuarioRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $usuario = $this->route('usuario');
        $id = $usuario instanceof User ? $usuario->id : null;

        return [
            'nombre_completo' => ['required', 'string', 'max:255'],
            'nombre_usuario' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', new UnicoConPapelera('users', 'nombre_usuario', $id)],
            'rol' => ['required', Rule::enum(Rol::class)],
            'cedula' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\- ]+$/', new UnicoConPapelera('users', 'cedula', $id)],
            'correo_electronico' => ['nullable', 'email', 'max:255', new UnicoConPapelera('users', 'correo_electronico', $id)],
            // Obligatoria al crear; al editar, vacía = no cambia.
            'password' => [$id === null ? 'required' : 'nullable', 'string', 'confirmed', Password::min(8)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre_usuario.regex' => 'El usuario solo admite letras, números, punto, guion y guion bajo, sin espacios.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombre_completo' => 'nombre completo',
            'nombre_usuario' => 'usuario',
            'cedula' => 'cédula',
            'correo_electronico' => 'correo',
            'password' => 'contraseña',
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['cedula', 'correo_electronico', 'nombre_usuario'] as $campo) {
            if (is_string($this->input($campo))) {
                $this->merge([$campo => trim($this->input($campo))]);
            }
        }
    }
}
