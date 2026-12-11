<?php

namespace Database\Factories;

use App\Modules\Catalog\Enums\EstadoCaja;
use App\Modules\Catalog\Models\Caja;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Caja>
 */
class CajaFactory extends Factory
{
    protected $model = Caja::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $numero = fake()->unique()->numberBetween(1, 999);

        return [
            'nombre' => "Caja {$numero}",
            'descripcion' => null,
            'estado' => EstadoCaja::Activa,
            'ubicacion' => null,
            'numero_caja' => $numero,
        ];
    }
}
