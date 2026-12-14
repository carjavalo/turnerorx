<?php

namespace Tests\Feature\Queue;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use App\Modules\Queue\Models\TurnoHistorial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F4-Q09 (cola general), F4-Q11 (transferir) y F4-Q12 (historial del asesor).
 */
class ColaGeneralYTransferenciaTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private User $asesor;

    private Servicio $citas;

    private Servicio $caja;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-11 09:00'));
        $this->citas = Servicio::factory()->create(['codigo' => 'AC', 'nombre' => 'Citas', 'requiere_priorizacion' => true]);
        $this->caja = Servicio::factory()->create(['codigo' => 'CJ', 'nombre' => 'Caja']);
        $this->asesor = $this->asesorEnCaja(3, [$this->citas, $this->caja]);
    }

    /**
     * @param  list<Servicio>  $servicios
     */
    private function asesorEnCaja(int $numeroCaja, array $servicios): User
    {
        $asesor = User::factory()->asesor()->create();
        $asesor->belongsToMany(Servicio::class, 'user_servicio')->attach(array_map(fn (Servicio $s) => $s->id, $servicios));
        $this->conSesionUnica($asesor);
        $caja = Caja::factory()->create(['numero_caja' => $numeroCaja]);
        $caja->forceFill(['asesor_activo_id' => $asesor->id, 'session_id' => $asesor->session_id, 'fecha_asignacion' => now()])->save();

        return $asesor;
    }

    private function turno(Servicio $servicio, int $numero, bool $prioritario = false): Turno
    {
        $factory = Turno::factory();

        return ($prioritario ? $factory->prioritario() : $factory)->create(['servicio_id' => $servicio->id, 'numero' => $numero]);
    }

    #[Test]
    public function la_cola_general_solo_existe_con_la_bandera(): void
    {
        $this->turno($this->citas, 1);

        $this->postJson('/asesor/turnos/siguiente-general')->assertNotFound();
        $this->getJson('/asesor/estado')->assertJsonPath('data.cola_general', null);
    }

    #[Test]
    public function la_cola_general_muestra_todos_los_servicios_prioritarios_arriba_y_el_sugerido(): void
    {
        config(['turnero.features.general_queue' => true]);
        $this->turno($this->citas, 1);
        $this->turno($this->caja, 1);
        $this->turno($this->caja, 2, prioritario: true);

        $this->getJson('/asesor/estado')
            ->assertJsonPath('data.cola_general.total', 3)
            ->assertJsonPath('data.cola_general.turnos.0.codigo', 'CJ-002')
            ->assertJsonPath('data.cola_general.sugerido.codigo', 'AC-001');

        $this->postJson('/asesor/turnos/siguiente-general')->assertOk()->assertJsonPath('data.turno_actual.codigo', 'AC-001');
    }

    #[Test]
    public function transfiere_la_misma_fila_al_final_o_de_primero_y_deja_el_paso_en_el_historial(): void
    {
        config(['turnero.features.transfer' => true]);
        $this->turno($this->caja, 5);
        $this->turno($this->caja, 6);
        $turno = $this->turno($this->citas, 1);
        $this->postJson('/asesor/turnos/siguiente-general')->assertNotFound();
        $this->postJson('/asesor/turnos/siguiente', ['servicios' => [$this->citas->id]])->assertOk();
        $this->travel(40)->seconds();

        $this->postJson("/asesor/turnos/{$turno->id}/transferir", ['servicio_id' => $this->caja->id, 'posicion' => 'primero'])
            ->assertOk()
            ->assertJsonPath('message', 'Turno AC-001 transferido a Caja, de primero en la cola.')
            ->assertJsonPath('data.turno_actual', null);

        $turno->refresh();
        $this->assertSame($this->caja->id, $turno->servicio_id);
        $this->assertSame($this->citas->id, $turno->servicio_origen_id);
        $this->assertSame(EstadoTurno::Pendiente, $turno->estado);
        $this->assertSame(4, $turno->orden_cola);
        $this->assertNull($turno->asesor_id);
        $this->assertSame(3, Turno::query()->count(), 'No crea una copia.');

        $tr = TurnoHistorial::query()->latest('id')->first()?->datos_adicionales['transferencia'] ?? [];
        $this->assertSame([$this->citas->id, $this->caja->id, $this->asesor->id, 40], [$tr['desde'], $tr['hacia'], $tr['asesor_id'], $tr['duracion']]);

        // En la cola de destino sale primero y conserva su código.
        $this->postJson('/asesor/turnos/siguiente', ['servicios' => [$this->caja->id]])->assertJsonPath('data.turno_actual.codigo', 'AC-001');
        $this->postJson("/asesor/turnos/{$turno->id}/transferir", ['servicio_id' => $this->citas->id, 'posicion' => 'ultimo'])->assertOk();
        $this->assertSame(1, $turno->refresh()->orden_cola); // Citas ya no tiene otros turnos hoy.
    }

    #[Test]
    public function no_transfiere_sin_bandera_ajeno_al_mismo_servicio_ni_a_un_grupo(): void
    {
        $turno = $this->turno($this->citas, 1);
        $this->postJson('/asesor/turnos/siguiente', ['servicios' => [$this->citas->id]]);
        $this->postJson("/asesor/turnos/{$turno->id}/transferir", ['servicio_id' => $this->caja->id, 'posicion' => 'ultimo'])->assertNotFound();

        config(['turnero.features.transfer' => true]);
        $this->postJson("/asesor/turnos/{$turno->id}/transferir", ['servicio_id' => $this->citas->id, 'posicion' => 'ultimo'])
            ->assertConflict()->assertJsonPath('code', 'mismo_servicio');

        $grupo = Servicio::factory()->create(['codigo' => null]);
        Servicio::factory()->create(['servicio_padre_id' => $grupo->id, 'codigo' => 'G1']);
        $this->postJson("/asesor/turnos/{$turno->id}/transferir", ['servicio_id' => $grupo->id, 'posicion' => 'ultimo'])
            ->assertConflict()->assertJsonPath('code', 'destino_invalido');

        $this->asesorEnCaja(4, [$this->citas]);
        $this->postJson("/asesor/turnos/{$turno->id}/transferir", ['servicio_id' => $this->caja->id, 'posicion' => 'ultimo'])
            ->assertConflict()->assertJsonPath('code', 'turno_no_disponible');
    }

    #[Test]
    public function la_estacion_recibe_los_destinos_solo_con_la_bandera(): void
    {
        $this->get('/asesor')->assertInertia(fn (Assert $page) => $page->where('destinos', []));

        config(['turnero.features.transfer' => true]);
        $this->get('/asesor')->assertInertia(fn (Assert $page) => $page->has('destinos', 2));
    }

    #[Test]
    public function el_historial_cuenta_atendidos_aplazados_y_transferidos_del_dia(): void
    {
        config(['turnero.features.transfer' => true]);
        $a = $this->turno($this->citas, 1, prioritario: true);
        $b = $this->turno($this->citas, 2);
        $c = $this->turno($this->citas, 3);

        $this->postJson('/asesor/turnos/especifico', ['codigo' => 'AC-1']);
        $this->travel(60)->seconds();
        $this->postJson("/asesor/turnos/{$a->id}/atender");
        $this->postJson('/asesor/turnos/especifico', ['codigo' => 'AC-2']);
        $this->travel(120)->seconds();
        $this->postJson("/asesor/turnos/{$b->id}/atender");
        $this->postJson('/asesor/turnos/especifico', ['codigo' => 'AC-3']);
        $this->postJson("/asesor/turnos/{$c->id}/transferir", ['servicio_id' => $this->caja->id, 'posicion' => 'ultimo']);

        $this->get('/asesor/historial')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Asesor/Historial')
            ->where('cifras.atendidos', 2)
            ->where('cifras.prioritarios', 1)
            ->where('cifras.promedio_segundos', 90)
            ->where('cifras.transferidos', 1)
            ->where('porServicio.0.atendidos', 2)
            ->has('turnos', 3)
            ->where('turnos.0.estado', 'transferido')
            ->where('turnos.0.detalle', 'A Caja'));

        $this->get('/asesor/historial?dia=2026-10-01')->assertRedirect();
        $this->get('/asesor/historial?dia=2026-12-10')->assertInertia(fn (Assert $page) => $page->where('cifras.atendidos', 0));
    }
}
