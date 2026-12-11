<?php

namespace App\Modules\Auth\Actions;

use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\SesionUnica;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\DB;

/**
 * Crea o actualiza un usuario (F4-C02).
 * - Al crear, la contraseña es obligatoria (el heredado permitía una vacía).
 * - Al editar, una contraseña vacía deja la actual.
 * - Si cambian la contraseña, el rol o el usuario de alguien con sesión abierta, esa sesión
 *   se cierra en su siguiente petición (debe volver a entrar con los datos nuevos).
 * - Nadie puede quitarse a sí mismo el rol de administrador, ni dejar la sede sin ninguno.
 */
final class GuardarUsuario
{
    public function __construct(private readonly SesionUnica $sesionUnica) {}

    /**
     * @param  array{nombre_completo: string, nombre_usuario: string, rol: string, cedula?: string|null, correo_electronico?: string|null, password?: string|null}  $datos
     */
    public function __invoke(array $datos, User $actor, ?User $usuario = null): User
    {
        return DB::transaction(function () use ($datos, $actor, $usuario): User {
            $rol = Rol::from($datos['rol']);
            $password = $datos['password'] ?? null;

            $valores = [
                'nombre_completo' => trim($datos['nombre_completo']),
                'nombre_usuario' => trim($datos['nombre_usuario']),
                'rol' => $rol,
                'cedula' => $this->textoOpcional($datos['cedula'] ?? null),
                'correo_electronico' => $this->textoOpcional($datos['correo_electronico'] ?? null),
            ];

            if ($usuario === null) {
                return User::query()->create([...$valores, 'password' => (string) $password]);
            }

            if ($usuario->esAdministrador() && $rol !== Rol::Administrador) {
                $this->asegurarQuedaAdministrador($usuario, $actor);
            }

            $cierraSesion = ($password !== null && $password !== '')
                || $usuario->rol !== $rol
                || $usuario->nombre_usuario !== $valores['nombre_usuario'];

            $usuario->fill($valores);

            if ($password !== null && $password !== '') {
                $usuario->password = $password;
            }

            $usuario->save();

            if ($cierraSesion && $usuario->id !== $actor->id) {
                $this->sesionUnica->liberar($usuario);
            }

            return $usuario;
        });
    }

    private function asegurarQuedaAdministrador(User $usuario, User $actor): void
    {
        if ($usuario->id === $actor->id) {
            throw new BusinessRuleException('No puede quitarse a sí mismo el rol de administrador.', 'rol_propio');
        }

        $otros = User::query()
            ->where('rol', Rol::Administrador->value)
            ->whereKeyNot($usuario->id)
            ->lockForUpdate()
            ->count();

        if ($otros === 0) {
            throw new BusinessRuleException('Debe quedar al menos un administrador.', 'ultimo_administrador');
        }
    }

    private function textoOpcional(?string $texto): ?string
    {
        return $texto === null || trim($texto) === '' ? null : trim($texto);
    }
}
