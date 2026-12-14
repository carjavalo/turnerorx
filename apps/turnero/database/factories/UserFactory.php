<?php

namespace Database\Factories;

use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre_completo' => fake()->name(),
            'correo_electronico' => fake()->unique()->safeEmail(),
            'rol' => Rol::Asesor,
            'cedula' => (string) fake()->unique()->numberBetween(10_000_000, 1_999_999_999),
            'nombre_usuario' => fake()->unique()->userName(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function administrador(): static
    {
        return $this->state(fn () => ['rol' => Rol::Administrador]);
    }

    public function asesor(): static
    {
        return $this->state(fn () => ['rol' => Rol::Asesor]);
    }
}
