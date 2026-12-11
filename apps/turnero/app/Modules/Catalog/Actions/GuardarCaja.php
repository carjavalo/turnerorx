<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Caja;

/**
 * Crea o actualiza una caja (F4-C03). Las reglas de ocupación (no desactivar ni eliminar
 * una caja en uso) llegan con F4-C04.
 */
final class GuardarCaja
{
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

        $caja->update($valores);

        return $caja;
    }

    private function textoOpcional(?string $texto): ?string
    {
        return $texto === null || trim($texto) === '' ? null : trim($texto);
    }
}
