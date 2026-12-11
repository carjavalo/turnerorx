<?php

namespace App\Modules\Queue\Actions;

use App\Modules\Catalog\Models\Caja;
use App\Modules\Queue\Enums\TipoLlamado;
use App\Modules\Queue\Models\LlamadoTurno;
use App\Modules\Queue\Models\Turno;
use App\Shared\Database\Transaccion;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Carbon;

/**
 * Vuelve a anunciar en la TV el turno que el asesor tiene llamado (F4-Q10, bandera
 * `recall`). No cambia el estado ni la hora del llamado (la duración cuenta desde el
 * primero): solo deja otro evento. El heredado movía fecha_llamado para que la TV lo notara.
 */
final class Rellamar
{
    /** Segundos mínimos entre anuncios del mismo turno: la voz tarda unos 6 s. */
    public const ESPERA_SEGUNDOS = 10;

    public function __invoke(int $asesorId, Caja $caja, Turno $turno): Turno
    {
        return Transaccion::conReintentos(function () use ($asesorId, $caja, $turno): Turno {
            $caja = ReglasDeLlamado::bloquearCaja($caja);
            $turno = Turno::query()->lockForUpdate()->findOrFail($turno->id);
            ReglasDeLlamado::exigirTurnoPropioLlamado($turno, $asesorId);

            $ultimo = LlamadoTurno::query()->where('turno_id', $turno->id)->max('created_at');
            if ($ultimo !== null && Carbon::parse($ultimo)->diffInSeconds(Carbon::now()) < self::ESPERA_SEGUNDOS) {
                throw new BusinessRuleException('El turno se acaba de anunciar. Espere unos segundos.', 'rellamado_reciente');
            }

            LlamadoTurno::registrar($turno, $caja, TipoLlamado::Rellamado);

            return $turno;
        });
    }
}
