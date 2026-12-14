<?php

namespace Database\Factories;

use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Enums\NivelServicio;
use App\Modules\Catalog\Models\Servicio;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Servicio>
 */
class ServicioFactory extends Factory
{
    protected $model = Servicio::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => ucfirst(fake()->unique()->words(2, true)),
            'descripcion' => null,
            'nivel' => NivelServicio::Servicio,
            'servicio_padre_id' => null,
            'estado' => EstadoServicio::Activo,
            'codigo' => strtoupper(fake()->unique()->lexify('???')),
            'orden' => 0,
            'ocultar_turno' => false,
            'requiere_priorizacion' => false,
        ];
    }

    public function subservicioDe(Servicio $padre): static
    {
        return $this->state(fn () => [
            'nivel' => NivelServicio::Subservicio,
            'servicio_padre_id' => $padre->id,
        ]);
    }

    public function inactivo(): static
    {
        return $this->state(fn () => ['estado' => EstadoServicio::Inactivo]);
    }
}
