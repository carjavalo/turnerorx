<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Servicio;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\DB;

/**
 * Saca un servicio de la Papelera. Un subservicio necesita a su servicio padre vigente.
 */
final class RestaurarServicio
{
    public function __invoke(int $id): Servicio
    {
        return DB::transaction(function () use ($id): Servicio {
            $servicio = Servicio::onlyTrashed()->with('padre')->lockForUpdate()->findOrFail($id);
            if ($servicio->padre?->trashed()) {
                throw new BusinessRuleException("Restaure primero el servicio «{$servicio->padre->nombre}», del que depende.", 'servicio_padre_eliminado');
            }
            $servicio->restore();

            return $servicio;
        });
    }
}
