<?php

namespace Tests\Feature\Queue;

use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * F4-Q03: kiosko público de turnos.
 */
class KioskoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function muestra_sin_sesion_solo_donde_se_puede_pedir_turno(): void
    {
        $citas = Servicio::factory()->create(['nombre' => 'Citas', 'codigo' => null, 'orden' => 1]);
        Servicio::factory()->subservicioDe($citas)->create(['nombre' => 'Asignación', 'codigo' => 'AC', 'requiere_priorizacion' => true]);
        Servicio::factory()->subservicioDe($citas)->create(['nombre' => 'Sin código', 'codigo' => null]);
        Servicio::factory()->create(['nombre' => 'Facturación', 'codigo' => 'F', 'orden' => 2]);
        Servicio::factory()->create(['nombre' => 'Sin código', 'codigo' => null, 'orden' => 3]);
        Servicio::factory()->inactivo()->create(['nombre' => 'Inactivo', 'codigo' => 'IN']);

        $this->get('/kiosko')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Kiosko/Inicio')
            ->has('servicios', 2)
            ->where('servicios.0.nombre', 'Citas')
            ->where('servicios.0.pregunta_prioridad', false)
            ->has('servicios.0.subservicios', 1)
            ->where('servicios.0.subservicios.0.nombre', 'Asignación')
            ->where('servicios.0.subservicios.0.pregunta_prioridad', true)
            ->where('servicios.1.nombre', 'Facturación'));
    }

    #[Test]
    public function emite_un_turno_y_responde_con_el_contrato_json(): void
    {
        $citas = Servicio::factory()->create(['nombre' => 'Citas', 'codigo' => null]);
        $sub = Servicio::factory()->subservicioDe($citas)->create(['nombre' => 'Asignación', 'codigo' => 'AC', 'requiere_priorizacion' => true]);

        $this->postJson('/kiosko/turnos', ['servicio_id' => $sub->id, 'prioridad' => 'prioritaria'])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.codigo', 'AC-001')
            ->assertJsonPath('data.servicio', 'Citas · Asignación')
            ->assertJsonPath('data.prioritario', true)
            ->assertJsonPath('message', 'Turno AC-001 emitido.');

        $this->postJson('/kiosko/turnos', ['servicio_id' => $sub->id])->assertJsonPath('data.codigo', 'AC-002')->assertJsonPath('data.prioritario', false);
        $this->assertSame(2, Turno::query()->count());
    }

    #[Test]
    public function los_errores_llegan_con_codigo_estable(): void
    {
        $inactivo = Servicio::factory()->inactivo()->create(['codigo' => 'X']);

        $this->postJson('/kiosko/turnos', [])->assertUnprocessable()->assertJsonPath('code', 'validation_failed');
        $this->postJson('/kiosko/turnos', ['servicio_id' => $inactivo->id])->assertConflict()->assertJsonPath('code', 'servicio_inactivo');
        $this->assertSame(0, Turno::query()->count());
    }

    #[Test]
    public function el_ticket_trae_un_qr_a_una_url_firmada_de_seguimiento(): void
    {
        $servicio = Servicio::factory()->create(['codigo' => 'F']);
        $this->postJson('/kiosko/turnos', ['servicio_id' => $servicio->id]);
        $respuesta = $this->postJson('/kiosko/turnos', ['servicio_id' => $servicio->id])->assertCreated();

        $this->assertStringStartsWith('<svg', (string) $respuesta->json('data.qr'));
        $url = (string) $respuesta->json('data.seguimiento');

        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Seguimiento/Turno')
            ->where('turno.codigo', 'F-002')
            ->where('turno.estado', 'pendiente')
            ->where('turno.delante', 1));

        // Cambiar el turno en la URL invalida la firma.
        $primero = Turno::query()->orderBy('id')->value('id');
        $this->get(preg_replace('#/seguimiento/\d+#', "/seguimiento/{$primero}", $url) ?? '')->assertForbidden();
    }
}
