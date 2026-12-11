<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Services\OcupacionCajas;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\DB;

/**
 * Elimina una caja (F4-C03) que nadie esté usando (F4-C04).
 */
final class EliminarCaja
{
    public function __construct(private readonly OcupacionCajas $ocupacion) {}

    public function __invoke(Caja $caja): void
    {
        DB::transaction(function () use ($caja): void {
            $caja = Caja::query()->with('asesorActivo')->lockForUpdate()->findOrFail($caja->id);
            $ocupante = $this->ocupacion->ocupante($caja);

            if ($ocupante !== null) {
                throw new BusinessRuleException(
                    "No se puede eliminar: {$ocupante->nombre_completo} está usando la caja {$caja->numero_caja}. Libérela primero.",
                    'caja_ocupada',
                );
            }

            $caja->delete();
        });
    }
}
