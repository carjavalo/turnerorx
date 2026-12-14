<?php

namespace App\Modules\Queue\Actions;

use App\Modules\Catalog\Models\Caja;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\TipoLlamado;
use App\Modules\Queue\Models\LlamadoTurno;
use App\Modules\Queue\Models\Turno;
use App\Shared\Database\Transaccion;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Carbon;

/**
 * Llama un turno por su código, p. ej. «AC-7» o «ac007» (F4-Q08): el paciente se acerca
 * con su ticket y el asesor lo atiende sin esperar la regla 5:1.
 *
 * Solo turnos del día de los servicios del asesor, pendientes o aplazados. Corrige el
 * heredado, que no bloqueaba la fila y dejaba llamar un turno que ya estaba llamado.
 */
final class LlamarEspecifico
{
    /**
     * @param  list<int>  $servicioIds
     */
    public function __invoke(int $asesorId, Caja $caja, string $codigoCompleto, array $servicioIds): Turno
    {
        [$codigo, $numero] = self::separar($codigoCompleto);

        return Transaccion::conReintentos(function () use ($asesorId, $caja, $codigo, $numero, $servicioIds): Turno {
            $caja = ReglasDeLlamado::bloquearCaja($caja);
            ReglasDeLlamado::bloquearServicios($servicioIds);
            ReglasDeLlamado::exigirSinTurnoEnCurso($asesorId);

            $turno = Turno::query()
                ->delDia(Carbon::now()->toDateString())
                ->where('codigo', $codigo)
                ->where('numero', $numero)
                ->whereIn('servicio_id', $servicioIds)
                ->lockForUpdate()
                ->first();
            $etiqueta = Turno::formatearCodigo($codigo, $numero);

            if ($turno === null) {
                throw new BusinessRuleException("No hay un turno {$etiqueta} de hoy en sus servicios.", 'turno_no_encontrado');
            }

            $tipo = match ($turno->estado) {
                EstadoTurno::Pendiente => TipoLlamado::Llamado,
                EstadoTurno::Aplazado => TipoLlamado::VolverALlamar,
                EstadoTurno::Llamado => throw new BusinessRuleException("El turno {$etiqueta} ya está llamado en otra caja.", 'turno_no_disponible'),
                default => throw new BusinessRuleException("El turno {$etiqueta} ya fue {$turno->estado->value}.", 'turno_no_disponible'),
            };

            $turno->update([
                'estado' => EstadoTurno::Llamado,
                'caja_id' => $caja->id,
                'asesor_id' => $asesorId,
                'fecha_llamado' => Carbon::now(),
            ]);
            LlamadoTurno::registrar($turno, $caja, $tipo);

            return $turno;
        });
    }

    /**
     * «AC-7», «ac 007» o «AC007» -> ['AC', 7].
     *
     * @return array{0: string, 1: int}
     */
    public static function separar(string $texto): array
    {
        if (preg_match('/^\s*([A-Za-z]{1,10})\s*-?\s*0*(\d{1,6})\s*$/', $texto, $m) !== 1 || (int) $m[2] < 1) {
            throw new BusinessRuleException('Escriba el código como aparece en el ticket, por ejemplo AC-007.', 'codigo_invalido');
        }

        return [strtoupper($m[1]), (int) $m[2]];
    }
}
