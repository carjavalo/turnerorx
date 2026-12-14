<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Models\Servicio;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Define qué servicios atiende un asesor (F4-C05). Reemplaza la lista completa.
 * - Solo a usuarios con rol Asesor y solo servicios activos (como el heredado).
 * - Los turnos se emiten en servicios sin subservicios, así que elegir un servicio que
 *   agrupa subservicios equivale a elegir todos sus subservicios activos (el heredado
 *   también los asignaba en bloque); se guardan los subservicios, no el grupo.
 */
final class AsignarServicios
{
    /**
     * @param  list<int>  $servicioIds
     * @return list<int> ids guardados
     */
    public function __invoke(User $asesor, array $servicioIds): array
    {
        if (! $asesor->esAsesor()) {
            throw new BusinessRuleException('Solo se asignan servicios a usuarios con rol Asesor.', 'solo_asesores');
        }

        return DB::transaction(function () use ($asesor, $servicioIds): array {
            $elegidos = Servicio::query()
                ->with(['subservicios' => fn ($q) => $q->where('estado', EstadoServicio::Activo->value)])
                ->whereKey(array_unique($servicioIds))
                ->get();

            if ($elegidos->contains(fn (Servicio $s) => $s->estado !== EstadoServicio::Activo)) {
                throw ValidationException::withMessages(['servicios' => 'Solo se pueden asignar servicios activos.']);
            }

            $ids = [];
            foreach ($elegidos as $servicio) {
                if ($servicio->subservicios->isNotEmpty()) {
                    array_push($ids, ...$servicio->subservicios->modelKeys());
                } else {
                    $ids[] = $servicio->id;
                }
            }

            $ids = array_values(array_unique(array_map('intval', $ids)));
            sort($ids);

            // Las asignaciones a servicios en la Papelera se conservan: si se restaura el
            // servicio, el asesor lo vuelve a tener.
            $enPapelera = Servicio::onlyTrashed()->asignadosA($asesor)->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $asesor->belongsToMany(Servicio::class, 'user_servicio', 'user_id', 'servicio_id')
                ->withTimestamps()
                ->sync([...$ids, ...$enPapelera]);

            return $ids;
        });
    }
}
