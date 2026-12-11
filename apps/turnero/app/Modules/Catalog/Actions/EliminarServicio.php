<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Servicio;
use App\Shared\Contracts\UsoEnTurnos;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\DB;

/**
 * Elimina un servicio (F4-C01). Si tiene subservicios hay que eliminarlos o moverlos antes.
 * Si tiene turnos (F4-Q01), vivos o en el historial, no se elimina: se desactiva.
 */
final class EliminarServicio
{
    public function __construct(private readonly UsoEnTurnos $usoEnTurnos) {}

    public function __invoke(Servicio $servicio): void
    {
        DB::transaction(function () use ($servicio): void {
            Servicio::query()->whereKey($servicio->id)->lockForUpdate()->first();

            if ($servicio->subservicios()->lockForUpdate()->exists()) {
                throw new BusinessRuleException(
                    'No se puede eliminar: tiene subservicios. Elimínelos o desactive el servicio.',
                    'servicio_con_subservicios',
                );
            }

            if ($this->usoEnTurnos->servicioTieneTurnos($servicio->id)) {
                throw new BusinessRuleException(
                    'No se puede eliminar: el servicio tiene turnos registrados. Desactívelo para que no se emitan más.',
                    'servicio_con_turnos',
                );
            }

            $servicio->delete();
        });
    }
}
