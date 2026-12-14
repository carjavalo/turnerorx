<?php

namespace App\Modules\Queue\Observers;

use App\Modules\Queue\Enums\TipoRegistro;
use App\Modules\Queue\Models\Turno;
use App\Modules\Queue\Models\TurnoHistorial;
use Illuminate\Support\Arr;

/**
 * Deja en turno_historial una copia del turno al crearlo, al cambiarlo y al eliminarlo
 * (como el heredado). Corre dentro de la misma transacción que el cambio.
 */
final class RegistrarHistorialTurno
{
    public function created(Turno $turno): void
    {
        TurnoHistorial::registrar($turno, TipoRegistro::Creacion);
    }

    public function updated(Turno $turno): void
    {
        $cambios = Arr::except($turno->getChanges(), ['updated_at']);

        if ($cambios === []) {
            return;
        }

        TurnoHistorial::registrar($turno, TipoRegistro::Actualizacion, [
            'cambios' => $cambios,
            'valores_anteriores' => array_intersect_key($turno->getRawOriginal(), $cambios),
            ...($turno->contextoHistorial ?? []),
        ]);
        $turno->contextoHistorial = null;
    }

    public function deleted(Turno $turno): void
    {
        TurnoHistorial::registrar($turno, TipoRegistro::Eliminacion, $turno->contextoHistorial);
    }
}
