<?php

namespace Tests\Feature\Queue;

use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Actions\EmitirTurno;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\Prioridad;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * F4-Q02: numeración diaria atómica por servicio.
 */
class EmitirTurnoTest extends TestCase
{
    use RefreshDatabase;

    private function emitir(Servicio $servicio, Prioridad $prioridad = Prioridad::Normal): string
    {
        return app(EmitirTurno::class)($servicio, $prioridad)->codigo_completo;
    }

    #[Test]
    public function normal_y_prioritario_comparten_la_secuencia_y_cada_dia_empieza_en_1(): void
    {
        // F0-03 caso 1.
        $cp = Servicio::factory()->create(['codigo' => 'CP', 'requiere_priorizacion' => true]);
        $this->travelTo(Carbon::parse('2026-12-11 08:00'));

        $this->assertSame('CP-001', $this->emitir($cp));
        $this->assertSame('CP-002', $this->emitir($cp, Prioridad::Prioritaria));

        $this->travelTo(Carbon::parse('2026-12-12 07:00'));
        $this->assertSame('CP-001', $this->emitir($cp));
    }

    #[Test]
    public function cada_servicio_lleva_su_propia_secuencia(): void
    {
        $a = Servicio::factory()->create(['codigo' => 'A']);
        $b = Servicio::factory()->create(['codigo' => 'B']);

        $this->assertSame('A-001', $this->emitir($a));
        $this->assertSame('B-001', $this->emitir($b));
        $this->assertSame('A-002', $this->emitir($a));
    }

    #[Test]
    public function el_turno_queda_pendiente_con_su_prioridad(): void
    {
        $servicio = Servicio::factory()->create(['codigo' => 'AC', 'requiere_priorizacion' => true]);

        $turno = app(EmitirTurno::class)($servicio, Prioridad::Prioritaria);

        $this->assertSame(EstadoTurno::Pendiente, $turno->estado);
        $this->assertTrue($turno->esPrioritario());
        $this->assertSame('AC', $turno->codigo);
        $this->assertSame(1, $turno->orden_cola);
        $this->assertCount(1, $turno->historial);
    }

    #[Test]
    public function si_el_servicio_no_pregunta_prioridad_el_turno_es_normal(): void
    {
        $servicio = Servicio::factory()->create(['codigo' => 'F', 'requiere_priorizacion' => false]);

        $this->assertFalse(app(EmitirTurno::class)($servicio, Prioridad::Prioritaria)->esPrioritario());
    }

    #[Test]
    public function no_emite_en_servicios_inactivos_que_agrupan_o_sin_codigo(): void
    {
        $padre = Servicio::factory()->create(['codigo' => 'C']);
        Servicio::factory()->subservicioDe($padre)->create(['codigo' => 'CA']);
        $casos = [
            'servicio_inactivo' => Servicio::factory()->inactivo()->create(['codigo' => 'X']),
            'servicio_con_subservicios' => $padre,
            'servicio_sin_codigo' => Servicio::factory()->create(['codigo' => null]),
        ];

        foreach ($casos as $codigo => $servicio) {
            try {
                $this->emitir($servicio);
                $this->fail("Debía rechazar: {$codigo}");
            } catch (BusinessRuleException $e) {
                $this->assertSame($codigo, $e->errorCode);
            }
        }
    }
}
