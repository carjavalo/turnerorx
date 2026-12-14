<?php

namespace App\Modules\Auth\Models;

use App\Modules\Auth\Enums\Rol;
use App\Shared\Database\BorradoLogico;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $nombre_completo
 * @property string|null $correo_electronico
 * @property Rol $rol
 * @property string|null $cedula
 * @property string $nombre_usuario
 * @property string|null $session_id
 * @property Carbon|null $session_start
 * @property Carbon|null $last_activity
 * @property string|null $last_ip
 */
#[Fillable(['nombre_completo', 'correo_electronico', 'rol', 'cedula', 'nombre_usuario', 'password'])]
#[Hidden(['password', 'remember_token', 'session_id'])]
class User extends Authenticatable
{
    use BorradoLogico;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    public function esAdministrador(): bool
    {
        return $this->rol === Rol::Administrador;
    }

    public function esAsesor(): bool
    {
        return $this->rol === Rol::Asesor;
    }

    public function tieneRol(Rol $rol): bool
    {
        return $this->rol === $rol;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rol' => Rol::class,
            'password' => 'hashed',
            'session_start' => 'datetime',
            'last_activity' => 'datetime',
        ];
    }
}
