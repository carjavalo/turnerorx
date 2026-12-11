<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\EstadoCaja;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Services\OcupacionCajas;
use App\Shared\Exceptions\BusinessRuleException;

/**
 * Crea o actualiza una caja (F4-C03). No se desactiva una caja que alguien está usando (F4-C04).
 */
final class GuardarCaja
{
    public function __construct(private readonly OcupacionCajas $ocupacion) {}

    /**
     * @param  array{nombre: string, descripcion?: string|null, estado: string, ubicacion?: string|null, numero_caja: int|string}  $datos
     */
    public function __invoke(array $datos, ?Caja $caja = null): Caja
    {
        $valores = [
            'nombre' => trim($datos['nombre']),
            'descripcion' => $this->textoOpcional($datos['descripcion'] ?? null),
            'estado' => $datos['estado'],
            'ubicacion' => $this->textoOpcional($datos['ubicacion'] ?? null),
            'numero_caja' => (int) $datos['numero_caja'],
        ];

        if ($caja === null) {
            return Caja::query()->create($valores);
        }

        if ($valores['estado'] === EstadoCaja::Inactiva->value && $caja->estado === EstadoCaja::Activa) {
            $ocupante = $this->ocupacion->ocupante($caja);

            if ($ocupante !== null) {
                throw new BusinessRuleException(
                    "No se puede desactivar: {$ocupante->nombre_completo} está usando la caja {$caja->numero_caja}. Libérela primero.",
                    'caja_ocupada',
                );
            }
        }

        $caja->update($valores);

        return $caja;
    }

    private function textoOpcional(?string $texto): ?string
    {
        return $texto === null || trim($texto) === '' ? null : trim($texto);
    }
}
