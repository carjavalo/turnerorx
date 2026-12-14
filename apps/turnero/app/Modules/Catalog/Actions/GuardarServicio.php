<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\NivelServicio;
use App\Modules\Catalog\Models\Servicio;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea o actualiza un servicio (F4-C01) aplicando las reglas del catálogo de dos niveles:
 * - Un subservicio cuelga de un servicio principal (que no sea él mismo ni otro subservicio).
 * - Un servicio con subservicios no puede volverse subservicio.
 * - Un servicio que agrupa subservicios activos no pregunta prioridad (la preguntan sus
 *   subservicios); al crear un subservicio se apaga en su padre, como en el heredado.
 * - Sin orden, va al final de sus hermanos.
 */
final class GuardarServicio
{
    /**
     * @param  array{nombre: string, descripcion?: string|null, nivel: string, servicio_padre_id?: int|string|null, estado: string, codigo?: string|null, orden?: int|string|null, ocultar_turno?: bool, requiere_priorizacion?: bool}  $datos
     */
    public function __invoke(array $datos, ?Servicio $servicio = null): Servicio
    {
        return DB::transaction(function () use ($datos, $servicio): Servicio {
            $nivel = NivelServicio::from($datos['nivel']);
            // Del formulario llegan como texto ("3"): se normalizan para comparar sin sorpresas.
            $padreId = $nivel === NivelServicio::Subservicio && isset($datos['servicio_padre_id']) ? (int) $datos['servicio_padre_id'] : null;

            if ($nivel === NivelServicio::Subservicio) {
                $this->validarPadre($padreId, $servicio);
            }

            $codigo = isset($datos['codigo']) ? strtoupper(trim($datos['codigo'])) : '';
            $tieneSubservicios = $servicio !== null && $servicio->subservicios()->exists();
            $tieneSubserviciosActivos = $servicio !== null && $servicio->subservicios()->where('estado', 'activo')->exists();

            $valores = [
                'nombre' => trim($datos['nombre']),
                'descripcion' => isset($datos['descripcion']) && trim($datos['descripcion']) !== '' ? trim($datos['descripcion']) : null,
                'nivel' => $nivel,
                'servicio_padre_id' => $padreId,
                'estado' => $datos['estado'],
                'codigo' => $codigo === '' ? null : $codigo,
                'ocultar_turno' => (bool) ($datos['ocultar_turno'] ?? false),
                'requiere_priorizacion' => ! $tieneSubserviciosActivos && (bool) ($datos['requiere_priorizacion'] ?? false),
                'orden' => isset($datos['orden']) ? (int) $datos['orden'] : null,
            ];

            if ($valores['orden'] === null) {
                $mismoGrupo = $servicio !== null && $servicio->servicio_padre_id === $padreId;
                $valores['orden'] = $mismoGrupo
                    ? $servicio->orden
                    : (int) Servicio::query()->where('servicio_padre_id', $padreId)->max('orden') + 1;
            }

            if ($servicio === null) {
                $servicio = Servicio::query()->create($valores);
            } else {
                if ($nivel === NivelServicio::Subservicio && $tieneSubservicios) {
                    throw ValidationException::withMessages([
                        'nivel' => 'Este servicio tiene subservicios: no puede convertirse en subservicio.',
                    ]);
                }

                $servicio->update($valores);
            }

            if ($padreId !== null) {
                Servicio::query()->whereKey($padreId)->update(['requiere_priorizacion' => false]);
            }

            return $servicio;
        });
    }

    private function validarPadre(?int $padreId, ?Servicio $servicio): void
    {
        $padre = $padreId === null ? null : Servicio::query()->lockForUpdate()->find($padreId);

        if ($padre === null || $padre->esSubservicio() || $padre->servicio_padre_id !== null) {
            throw ValidationException::withMessages([
                'servicio_padre_id' => 'Elija un servicio principal.',
            ]);
        }

        if ($servicio !== null && $padre->id === $servicio->id) {
            throw ValidationException::withMessages([
                'servicio_padre_id' => 'Un servicio no puede ser subservicio de sí mismo.',
            ]);
        }
    }
}
