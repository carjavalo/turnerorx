<?php

namespace App\Modules\Queue\Actions;

use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * llamado -> atendido (F4-Q07). Guarda cuánto duró la atención desde el llamado (segundos).
 */
final class AtenderTurno
{
    public function __invoke(int $asesorId, Turno $turno): Turno
    {
        return DB::transaction(function () use ($asesorId, $turno): Turno {
            $turno = Turno::query()->lockForUpdate()->findOrFail($turno->id);
            ReglasDeLlamado::exigirTurnoPropioLlamado($turno, $asesorId);

            $turno->update([
                'estado' => EstadoTurno::Atendido,
                'fecha_atencion' => Carbon::now(),
                'fecha_finalizacion' => Carbon::now(),
                'duracion_atencion' => ReglasDeLlamado::segundosDesdeLlamado($turno),
            ]);

            return $turno;
        });
    }
}
