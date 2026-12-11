<?php

namespace App\Modules\Auth\Actions;

use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Models\User;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\DB;

/**
 * Elimina un usuario (F4-C02). No se puede eliminar a sí mismo ni al último administrador.
 * Si tenía una sesión abierta, su siguiente petición ya no lo encuentra y vuelve al login.
 */
final class EliminarUsuario
{
    public function __invoke(User $usuario, User $actor): void
    {
        if ($usuario->id === $actor->id) {
            throw new BusinessRuleException('No puede eliminar su propio usuario.', 'usuario_propio');
        }

        DB::transaction(function () use ($usuario): void {
            if ($usuario->esAdministrador()) {
                $otros = User::query()
                    ->where('rol', Rol::Administrador->value)
                    ->whereKeyNot($usuario->id)
                    ->lockForUpdate()
                    ->count();

                if ($otros === 0) {
                    throw new BusinessRuleException('Debe quedar al menos un administrador.', 'ultimo_administrador');
                }
            }

            $usuario->delete();
        });
    }
}
