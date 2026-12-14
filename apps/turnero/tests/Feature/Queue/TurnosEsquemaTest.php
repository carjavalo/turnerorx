<?php

namespace Tests\Feature\Queue;

use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\Prioridad;
use App\Modules\Queue\Enums\TipoRegistro;
use App\Modules\Queue\Models\Turno;
use App\Modules\Queue\Models\TurnoHistorial;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * F4-Q01: esquema de turnos e historial.
 */
class TurnosEsquemaTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function al_emitir_deduce_dia_operativo_servicio_de_origen_y_orden(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 09:15:00'));
        $servicio = Servicio::factory()->create(['codigo' => 'AC']);

        $turno = Turno::query()->create(['codigo' => 'AC', 'numero' => 7, 'servicio_id' => $servicio->id])->refresh();

        $this->assertSame('2026-12-11', $turno->fecha_operacion);
        $this->assertSame($servicio->id, $turno->servicio_origen_id);
        $this->assertSame(7, $turno->orden_cola);
        $this->assertSame('AC-007', $turno->codigo_completo);
        $this->assertSame(EstadoTurno::Pendiente, $turno->estado);
        $this->assertSame(Prioridad::Normal->value, $turno->prioridad);
        $this->assertSame('2026-12-11 09:15:00', $turno->fecha_creacion->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function el_dia_operativo_es_el_de_bogota_y_no_el_utc(): void
    {
        // 04:30 UTC del 12 son las 23:30 del 11 en Bogotá.
        $this->travelTo(Carbon::parse('2026-12-12 04:30:00', 'UTC'));

        $this->assertSame('2026-12-11', Turno::factory()->create()->fecha_operacion);
    }

    #[Test]
    public function el_numero_es_unico_por_servicio_de_origen_y_dia(): void
    {
        $citas = Servicio::factory()->create();
        $caja = Servicio::factory()->create();
        Turno::factory()->create(['servicio_id' => $citas->id, 'numero' => 1, 'fecha_operacion' => '2026-12-11']);

        // Otro servicio u otro día pueden repetir el número.
        Turno::factory()->create(['servicio_id' => $caja->id, 'numero' => 1, 'fecha_operacion' => '2026-12-11']);
        Turno::factory()->create(['servicio_id' => $citas->id, 'numero' => 1, 'fecha_operacion' => '2026-12-12']);

        $this->expectException(UniqueConstraintViolationException::class);
        Turno::factory()->create(['servicio_id' => $citas->id, 'numero' => 1, 'fecha_operacion' => '2026-12-11']);
    }

    #[Test]
    public function un_turno_transferido_conserva_su_numero_de_origen(): void
    {
        $origen = Servicio::factory()->create();
        $destino = Servicio::factory()->create();
        $turno = Turno::factory()->create(['servicio_id' => $origen->id, 'numero' => 5]);
        Turno::factory()->create(['servicio_id' => $destino->id, 'numero' => 5]);

        // El mismo ticket pasa a la cola del destino sin chocar con el 5 propio del destino.
        $turno->update(['servicio_id' => $destino->id, 'orden_cola' => 0]);

        $this->assertSame($origen->id, $turno->refresh()->servicio_origen_id);
        $this->assertSame(5, $turno->numero);
    }

    #[Test]
    public function cada_cambio_queda_en_el_historial(): void
    {
        $turno = Turno::factory()->create(['numero' => 3]);
        $turno->update(['estado' => EstadoTurno::Llamado, 'fecha_llamado' => Carbon::now()]);
        $turno->save(); // sin cambios: no registra nada
        $id = $turno->id;
        $turno->delete();

        $historial = TurnoHistorial::query()->where('turno_original_id', $id)->orderBy('id')->get();

        $this->assertSame(
            [TipoRegistro::Creacion, TipoRegistro::Actualizacion, TipoRegistro::Eliminacion],
            $historial->pluck('tipo_backup')->all(),
        );
        $this->assertSame(EstadoTurno::Pendiente, $historial[0]->estado);
        $this->assertSame(EstadoTurno::Llamado, $historial[1]->estado);
        $this->assertSame('llamado', $historial[1]->datos_adicionales['cambios']['estado'] ?? null);
        $this->assertSame('pendiente', $historial[1]->datos_adicionales['valores_anteriores']['estado'] ?? null);
        $this->assertArrayNotHasKey('updated_at', $historial[1]->datos_adicionales['cambios'] ?? []);
        $this->assertSame(3, $historial[2]->numero);
        $this->assertModelMissing($turno);
    }

    #[Test]
    public function desde_prioridad_4_es_prioritario(): void
    {
        $this->assertFalse(Turno::factory()->make(['prioridad' => 3])->esPrioritario());
        $this->assertTrue(Turno::factory()->make(['prioridad' => 4])->esPrioritario());
        $this->assertTrue(Turno::factory()->prioritario()->make()->esPrioritario());
        $this->assertSame(Prioridad::Normal, Prioridad::desdeValor(1));
    }
}
