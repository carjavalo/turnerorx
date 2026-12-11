<?php

namespace Database\Factories;

use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\Prioridad;
use App\Modules\Queue\Models\Turno;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Turno>
 */
class TurnoFactory extends Factory
{
    protected $model = Turno::class;

    private static int $siguiente = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $numero = ++self::$siguiente;

        return [
            'servicio_id' => Servicio::factory(),
            'numero' => $numero,
            'codigo' => fn (array $a): string => sprintf(
                '%s-%03d',
                Servicio::query()->find($a['servicio_id'])->codigo ?? 'T',
                $a['numero'],
            ),
            'estado' => EstadoTurno::Pendiente,
            'prioridad' => Prioridad::Normal->value,
        ];
    }

    public function prioritario(): static
    {
        return $this->state(['prioridad' => Prioridad::Prioritaria->value]);
    }

    public function llamado(?int $cajaId = null, ?int $asesorId = null): static
    {
        return $this->state([
            'estado' => EstadoTurno::Llamado,
            'caja_id' => $cajaId,
            'asesor_id' => $asesorId,
            'fecha_llamado' => Carbon::now(),
        ]);
    }

    public function atendido(?int $cajaId = null, ?int $asesorId = null): static
    {
        return $this->state([
            'estado' => EstadoTurno::Atendido,
            'caja_id' => $cajaId,
            'asesor_id' => $asesorId,
            'fecha_llamado' => Carbon::now()->subMinutes(5),
            'fecha_atencion' => Carbon::now(),
            'fecha_finalizacion' => Carbon::now(),
            'duracion_atencion' => 300,
        ]);
    }
}
