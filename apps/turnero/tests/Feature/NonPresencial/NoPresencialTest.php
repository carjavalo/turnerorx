<?php

namespace Tests\Feature\NonPresencial;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\NonPresencial\Models\SesionNoPresencial;
use App\Modules\Queue\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * Canal no presencial sin buzón (F4-N01): actividad escrita a mano, bloqueo de llamados y
 * registro de la duración.
 */
class NoPresencialTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private User $asesor;

    private Servicio $servicio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-11 09:00'));
        $this->servicio = Servicio::factory()->create(['codigo' => 'AC']);
        $this->asesor = $this->asesorEnCaja(2);
    }

    private function asesorEnCaja(int $numero): User
    {
        $asesor = User::factory()->asesor()->create();
        $asesor->belongsToMany(Servicio::class, 'user_servicio')->attach($this->servicio->id);
        $this->conSesionUnica($asesor);
        Caja::factory()->create(['numero_caja' => $numero])
            ->forceFill(['asesor_activo_id' => $asesor->id, 'session_id' => $asesor->session_id, 'fecha_asignacion' => now()])
            ->save();

        return $asesor;
    }

    #[Test]
    public function el_asesor_sale_de_la_ventanilla_no_llama_turnos_y_al_volver_queda_la_duracion(): void
    {
        Turno::factory()->create(['servicio_id' => $this->servicio->id, 'numero' => 1]);

        $this->postJson('/asesor/no-presencial/iniciar', ['actividad' => '  Llamada para reprogramar cita  '])
            ->assertOk()
            ->assertJsonPath('data.actual.actividad', 'Llamada para reprogramar cita');

        $this->postJson('/asesor/turnos/siguiente', ['servicios' => [$this->servicio->id]])->assertConflict()->assertJsonPath('code', 'en_no_presencial');
        $this->postJson('/asesor/turnos/especifico', ['codigo' => 'AC-1'])->assertConflict()->assertJsonPath('code', 'en_no_presencial');
        $this->getJson('/asesor/estado')->assertJsonPath('data.no_presencial.actividad', 'Llamada para reprogramar cita');
        $this->postJson('/asesor/no-presencial/iniciar', ['actividad' => 'Otra'])->assertConflict()->assertJsonPath('code', 'no_presencial_en_curso');

        $this->travel(150)->seconds();
        $this->postJson('/asesor/no-presencial/finalizar')
            ->assertOk()
            ->assertJsonPath('message', 'Volvió a la ventanilla. La actividad duró 2 min.')
            ->assertJsonPath('data.actual', null)
            ->assertJsonPath('data.hoy.0.duracion', 150)
            ->assertJsonPath('data.total_segundos', 150);

        $this->getJson('/asesor/estado')->assertJsonPath('data.no_presencial', null);
        $this->postJson('/asesor/turnos/siguiente', ['servicios' => [$this->servicio->id]])->assertOk();
        $this->postJson('/asesor/no-presencial/finalizar')->assertConflict()->assertJsonPath('code', 'sin_no_presencial');
    }

    #[Test]
    public function exige_caja_actividad_y_que_no_haya_un_turno_en_curso(): void
    {
        $this->postJson('/asesor/no-presencial/iniciar', ['actividad' => ''])->assertUnprocessable()->assertJsonValidationErrors('actividad');

        Turno::factory()->create(['servicio_id' => $this->servicio->id, 'numero' => 1]);
        $this->postJson('/asesor/turnos/siguiente', ['servicios' => [$this->servicio->id]])->assertOk();
        $this->postJson('/asesor/no-presencial/iniciar', ['actividad' => 'Correo'])->assertConflict()->assertJsonPath('code', 'turno_en_curso');

        Caja::query()->update(['asesor_activo_id' => null, 'session_id' => null]);
        $this->postJson('/asesor/no-presencial/iniciar', ['actividad' => 'Correo'])->assertConflict()->assertJsonPath('code', 'sin_caja');
    }

    #[Test]
    public function al_cerrar_sesion_se_cierra_la_actividad_abierta(): void
    {
        $this->postJson('/asesor/no-presencial/iniciar', ['actividad' => 'Trámite'])->assertOk();
        $this->travel(60)->seconds();

        $this->post('/logout')->assertRedirect();

        $sesion = SesionNoPresencial::query()->sole();
        $this->assertSame(60, $sesion->duracion_segundos);
        $this->assertNotNull($sesion->fin);
    }

    #[Test]
    public function las_paginas_muestran_la_actividad_al_asesor_y_al_administrador(): void
    {
        $this->postJson('/asesor/no-presencial/iniciar', ['actividad' => 'Trámite'])->assertOk();
        $this->get('/asesor/no-presencial')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Asesor/NoPresencial')
            ->where('tieneCaja', true)
            ->where('bandeja', false)
            ->where('estado.actual.actividad', 'Trámite'));

        $otro = $this->asesorEnCaja(3);
        $this->postJson('/asesor/no-presencial/iniciar', ['actividad' => 'Llamada'])->assertOk();
        $this->travel(90)->seconds();
        $this->postJson('/asesor/no-presencial/finalizar')->assertOk();

        $this->conSesionUnica(User::factory()->administrador()->create());
        $this->get('/admin/no-presencial')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/NoPresencial/Index')
            ->has('activas', 1)
            ->where('activas.0.asesor', $this->asesor->nombre_completo)
            ->where('terminadas.0.asesor', $otro->nombre_completo)
            ->where('cifras.sesiones', 1)
            ->where('cifras.total_segundos', 90)
            ->where('gmail', null));
    }

    #[Test]
    public function sin_la_bandera_no_hay_bandeja_ni_conexion_de_gmail(): void
    {
        $this->getJson('/asesor/no-presencial/correos')->assertNotFound();

        $this->conSesionUnica(User::factory()->administrador()->create());
        $this->post('/admin/gmail/conectar')->assertNotFound();
    }
}
