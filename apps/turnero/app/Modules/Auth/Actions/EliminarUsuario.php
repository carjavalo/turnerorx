<?php

namespace App\Modules\Auth\Actions;

use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Events\UsuarioEliminado;
use App\Modules\Auth\Models\User;
use App\Shared\Contracts\UsoEnTurnos;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\DB;

/**
 * Elimina un usuario (F4-C02): pasa a la Papelera (ADR-13) y se puede restaurar. No se
 * puede eliminar a sí mismo ni al último administrador. Si atendió turnos (F4-Q01) no se
 * elimina: el historial debe decir quién atendió.
 *
 * Se cierran sus sesiones (no vuelve a entrar), se sueltan sus cajas y se cierra su
 * actividad no presencial (UsuarioEliminado), lo que antes hacía la base al borrarlo.
 */
final class EliminarUsuario
{
    public function __construct(private readonly UsoEnTurnos $usoEnTurnos) {}

    public function __invoke(User $usuario, User $actor): void
    {
        if ($usuario->id === $actor->id) {
            throw new BusinessRuleException('No puede eliminar su propio usuario.', 'usuario_propio');
        }

        DB::transaction(function () use ($usuario): void {
            User::query()->whereKey($usuario->id)->lockForUpdate()->first();

            if ($this->usoEnTurnos->usuarioTieneTurnos($usuario->id)) {
                throw new BusinessRuleException(
                    'No se puede eliminar: atendió turnos y debe quedar en el historial. Si ya no debe entrar, cámbiele la contraseña.',
                    'usuario_con_turnos',
                );
            }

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
            DB::table('sessions')->where('user_id', $usuario->id)->delete();
            $usuario->forceFill(['session_id' => null])->saveQuietly();
            UsuarioEliminado::dispatch($usuario);
        });
    }
}
