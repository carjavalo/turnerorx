<?php

namespace Tests\Feature\Queue;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\TipoLlamado;
use App\Modules\Queue\Models\LlamadoTurno;
use App\Modules\Queue\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F4-Q06 y F4-Q07: llamar siguiente, atender, aplazar y volver a llamar.
 */
class LlamadoAsesorTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private User $asesor;

    private Caja $caja;

    private Servicio $servicio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-11 09:00'));
        $this->servicio = Servicio::factory()->create(['codigo' => 'AC', 'requiere_priorizacion' => true]);
        $this->asesor = $this->asesorEnCaja(3, [$this->servicio]);
    }

    /**
     * Asesor con sesión, la caja indicada tomada y servicios asignados.
     *
     * @param  list<Servicio>  $servicios
     */
    private function asesorEnCaja(int $numeroCaja, array $servicios): User
    {
        $asesor = User::factory()->asesor()->create();
        $asesor->belongsToMany(Servicio::class, 'user_servicio')->attach(array_map(fn (Servicio $s) => $s->id, $servicios));
        $this->conSesionUnica($asesor);
        $this->caja = Caja::factory()->create(['numero_caja' => $numeroCaja]);
        $this->caja->forceFill(['asesor_activo_id' => $asesor->id, 'session_id' => $asesor->session_id, 'fecha_asignacion' => now()])->save();

        return $asesor;
    }

    private function turno(int $numero, bool $prioritario = false, ?Servicio $servicio = null): Turno
    {
        $factory = Turno::factory();

        return ($prioritario ? $factory->prioritario() : $factory)->create(['servicio_id' => ($servicio ?? $this->servicio)->id, 'numero' => $numero]);
    }

    /**
     * @param  list<int>|null  $servicios
     * @return TestResponse<JsonResponse>
     */
    private function llamar(?array $servicios = null): TestResponse
    {
        return $this->postJson('/asesor/turnos/siguiente', ['servicios' => $servicios ?? [$this->servicio->id]]);
    }

    #[Test]
    public function llama_el_siguiente_lo_asigna_a_su_caja_y_deja_el_evento_para_la_tv(): void
    {
        $this->turno(2);
        $primero = $this->turno(1);

        $this->llamar()
            ->assertOk()
            ->assertJsonPath('message', 'Llamando el turno AC-001.')
            ->assertJsonPath('data.turno_actual.codigo', 'AC-001')
            ->assertJsonPath('data.grupos.0.pendientes', 1);

        $primero->refresh();
        $this->assertSame(EstadoTurno::Llamado, $primero->estado);
        $this->assertSame($this->caja->id, $primero->caja_id);
        $this->assertSame($this->asesor->id, $primero->asesor_id);

        $evento = LlamadoTurno::query()->sole();
        $this->assertSame('AC-001', $evento->codigo);
        $this->assertSame(3, $evento->numero_caja);
        $this->assertSame(TipoLlamado::Llamado, $evento->tipo);
    }

    #[Test]
    public function no_llama_otro_con_un_turno_en_curso(): void
    {
        $this->turno(1);
        $this->turno(2);
        $this->llamar()->assertOk();

        $this->llamar()->assertConflict()->assertJsonPath('code', 'turno_en_curso')->assertJsonPath('message', 'Primero atienda o aplace el turno AC-001.');
    }

    #[Test]
    public function rechaza_sin_turnos_sin_caja_o_con_servicios_ajenos(): void
    {
        $this->llamar()->assertConflict()->assertJsonPath('code', 'sin_turnos');

        $ajeno = Servicio::factory()->create(['codigo' => 'X']);
        $this->llamar([$ajeno->id])->assertConflict()->assertJsonPath('code', 'servicio_no_asignado');

        $oculto = Servicio::factory()->create(['codigo' => 'O', 'ocultar_turno' => true]);
        $this->asesor->belongsToMany(Servicio::class, 'user_servicio')->attach($oculto->id);
        $this->llamar([$oculto->id])->assertConflict()->assertJsonPath('code', 'servicio_no_asignado');

        $this->caja->forceFill(['asesor_activo_id' => null, 'session_id' => null])->save();
        $this->turno(1);
        $this->llamar()->assertConflict()->assertJsonPath('code', 'sin_caja');
    }

    #[Test]
    public function aplica_la_regla_5_a_1_entre_llamados(): void
    {
        foreach (range(1, 6) as $n) {
            $this->turno($n);
        }
        $this->turno(7, prioritario: true);
        $orden = [];

        foreach (range(1, 7) as $_) {
            $codigo = $this->llamar()->assertOk()->json('data.turno_actual.codigo');
            $orden[] = $codigo;
            $this->postJson('/asesor/turnos/'.Turno::query()->where('estado', 'llamado')->value('id').'/atender')->assertOk();
        }

        $this->assertSame(['AC-001', 'AC-002', 'AC-003', 'AC-004', 'AC-005', 'AC-007', 'AC-006'], $orden);
    }

    #[Test]
    public function atender_guarda_la_duracion_y_cuenta_en_atendidos_de_hoy(): void
    {
        $turno = $this->turno(1);
        $this->llamar();
        $this->travel(90)->seconds();

        $this->postJson("/asesor/turnos/{$turno->id}/atender")
            ->assertOk()
            ->assertJsonPath('data.turno_actual', null)
            ->assertJsonPath('data.atendidos_hoy', 1);

        $turno->refresh();
        $this->assertSame(EstadoTurno::Atendido, $turno->estado);
        $this->assertSame(90, $turno->duracion_atencion);
        $this->assertNotNull($turno->fecha_finalizacion);
    }

    #[Test]
    public function aplazar_y_volver_a_llamar(): void
    {
        $turno = $this->turno(1);
        $this->llamar();

        $this->postJson("/asesor/turnos/{$turno->id}/aplazar")
            ->assertOk()
            ->assertJsonPath('data.aplazados.0.codigo', 'AC-001')
            ->assertJsonPath('data.turno_actual', null);
        $this->assertSame(EstadoTurno::Aplazado, $turno->refresh()->estado);

        // El aplazado no vuelve a salir en «Llamar siguiente».
        $this->llamar()->assertConflict()->assertJsonPath('code', 'sin_turnos');

        $this->postJson("/asesor/turnos/{$turno->id}/volver-a-llamar")
            ->assertOk()
            ->assertJsonPath('data.turno_actual.codigo', 'AC-001')
            ->assertJsonPath('data.aplazados', []);
        $this->assertSame(
            [TipoLlamado::Llamado, TipoLlamado::VolverALlamar],
            LlamadoTurno::query()->orderBy('id')->pluck('tipo')->all(),
        );
    }

    #[Test]
    public function otro_asesor_no_atiende_un_turno_ajeno(): void
    {
        $turno = $this->turno(1);
        $this->llamar();

        $this->asesorEnCaja(4, [$this->servicio]);
        $this->postJson("/asesor/turnos/{$turno->id}/atender")->assertConflict()->assertJsonPath('code', 'turno_no_disponible');
        $this->postJson("/asesor/turnos/{$turno->id}/aplazar")->assertConflict()->assertJsonPath('code', 'turno_no_disponible');
    }

    #[Test]
    public function con_turno_en_curso_no_suelta_ni_cambia_la_caja(): void
    {
        $this->turno(1);
        $this->llamar();
        $otra = Caja::factory()->create();

        $this->from('/asesor')->delete('/asesor/caja')->assertSessionHasErrors('turno_en_curso');
        $this->from('/asesor')->post('/asesor/caja', ['caja_id' => $otra->id])->assertSessionHasErrors('turno_en_curso');
        $this->assertSame($this->asesor->id, $this->caja->refresh()->asesor_activo_id);
    }

    #[Test]
    public function el_polling_del_estado_no_renueva_la_sesion(): void
    {
        $this->turno(1);
        $antes = $this->asesor->refresh()->last_activity;
        $this->travel(5)->minutes();

        $this->getJson('/asesor/estado')->assertOk()->assertJsonPath('data.grupos.0.pendientes', 1);

        $this->assertEquals($antes, $this->asesor->refresh()->last_activity);
    }

    #[Test]
    public function la_estacion_llega_con_el_estado_inicial(): void
    {
        $this->turno(1, prioritario: true);

        $this->get('/asesor')->assertInertia(fn (Assert $page) => $page
            ->where('estacion.grupos.0.nombre', $this->servicio->nombre)
            ->where('estacion.grupos.0.prioritarios', 1)
            ->where('estacion.turno_actual', null));
    }

    #[Test]
    public function cada_servicio_trae_sus_turnos_en_espera_prioritarios_arriba(): void
    {
        $this->turno(1);
        $this->turno(2, prioritario: true);
        $this->turno(3)->update(['estado' => EstadoTurno::Aplazado]);

        $this->getJson('/asesor/estado')
            ->assertOk()
            ->assertJsonCount(2, 'data.grupos.0.turnos')
            ->assertJsonPath('data.grupos.0.turnos.0.codigo', 'AC-002')
            ->assertJsonPath('data.grupos.0.turnos.0.prioritario', true)
            ->assertJsonPath('data.grupos.0.turnos.1.codigo', 'AC-001')
            ->assertJsonPath('data.grupos.0.turnos.1.transferido', false);
    }

    #[Test]
    public function llama_un_turno_especifico_por_su_codigo_sin_esperar_la_regla(): void
    {
        $this->turno(1);
        $this->turno(2);
        $aplazado = $this->turno(3);
        $aplazado->update(['estado' => EstadoTurno::Aplazado]);

        $this->postJson('/asesor/turnos/especifico', ['codigo' => 'ac 002'])
            ->assertOk()
            ->assertJsonPath('data.turno_actual.codigo', 'AC-002');
        $this->postJson('/asesor/turnos/especifico', ['codigo' => 'AC-1'])->assertConflict()->assertJsonPath('code', 'turno_en_curso');

        $this->postJson('/asesor/turnos/'.Turno::query()->where('numero', 2)->value('id').'/atender')->assertOk();
        $this->postJson('/asesor/turnos/especifico', ['codigo' => 'AC003'])->assertOk()->assertJsonPath('data.turno_actual.codigo', 'AC-003');
        $this->assertSame(TipoLlamado::VolverALlamar, LlamadoTurno::query()->latest('id')->first()?->tipo);
    }

    #[Test]
    public function el_turno_especifico_valida_codigo_servicio_y_estado(): void
    {
        $this->turno(1);
        $this->postJson('/asesor/turnos/especifico', ['codigo' => '7'])->assertConflict()->assertJsonPath('code', 'codigo_invalido');
        $this->postJson('/asesor/turnos/especifico', ['codigo' => 'AC-9'])->assertConflict()->assertJsonPath('code', 'turno_no_encontrado');

        $ajeno = Servicio::factory()->create(['codigo' => 'X']);
        $this->turno(1, servicio: $ajeno);
        $this->postJson('/asesor/turnos/especifico', ['codigo' => 'X-1'])->assertConflict()->assertJsonPath('code', 'turno_no_encontrado');

        // Ya llamado por otro asesor: no se lo quita (el heredado sí).
        $otro = $this->asesorEnCaja(4, [$this->servicio]);
        $this->postJson('/asesor/turnos/especifico', ['codigo' => 'AC-1'])->assertOk();
        $this->asesorEnCaja(5, [$this->servicio]);
        $this->postJson('/asesor/turnos/especifico', ['codigo' => 'AC-1'])->assertConflict()->assertJsonPath('code', 'turno_no_disponible');
        $this->assertSame($otro->id, Turno::query()->where('numero', 1)->where('servicio_id', $this->servicio->id)->value('asesor_id'));
    }

    #[Test]
    public function rellamar_requiere_la_bandera_y_deja_otro_evento_sin_cambiar_la_hora(): void
    {
        $turno = $this->turno(1);
        $this->llamar();
        $this->postJson("/asesor/turnos/{$turno->id}/rellamar")->assertNotFound();

        config(['turnero.features.recall' => true]);
        $llamadoEn = $turno->refresh()->fecha_llamado;
        $this->postJson("/asesor/turnos/{$turno->id}/rellamar")->assertConflict()->assertJsonPath('code', 'rellamado_reciente');

        $this->travel(15)->seconds();
        $this->postJson("/asesor/turnos/{$turno->id}/rellamar")->assertOk()->assertJsonPath('message', 'Anunciando otra vez el turno AC-001.');

        $this->assertEquals($llamadoEn, $turno->refresh()->fecha_llamado);
        $this->assertSame(TipoLlamado::Rellamado, LlamadoTurno::query()->latest('id')->first()?->tipo);
    }
}
