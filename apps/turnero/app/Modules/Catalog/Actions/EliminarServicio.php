<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Servicio;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\DB;

/**
 * Elimina un servicio (F4-C01). Si tiene subservicios hay que eliminarlos o moverlos antes.
 * Cuando existan turnos (F4-Q01) tampoco se podrá eliminar uno con historial: para dejar
 * de usarlo se desactiva.
 */
final class EliminarServicio
{
    public function __invoke(Servicio $servicio): void
    {
        DB::transaction(function () use ($servicio): void {
            if ($servicio->subservicios()->lockForUpdate()->exists()) {
                throw new BusinessRuleException(
                    'No se puede eliminar: tiene subservicios. Elimínelos o desactive el servicio.',
                    'servicio_con_subservicios',
                );
            }

            $servicio->delete();
        });
    }
}
