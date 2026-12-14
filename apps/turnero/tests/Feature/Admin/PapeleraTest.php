<?php

namespace Tests\Feature\Admin;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Display\Enums\TipoMultimedia;
use App\Modules\Display\Models\Multimedia;
use App\Modules\NonPresencial\Models\SesionNoPresencial;
use App\Modules\Queue\Actions\EmitirTurno;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\TipoRegistro;
use App\Modules\Queue\Models\Turno;
use App\Modules\Queue\Models\TurnoHistorial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * Borrado lógico y Papelera (ADR-13): nada se borra de la base; se sabe quién lo eliminó y
 * cuándo, y se puede restaurar.
 */
class PapeleraTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-11 09:00'));
        $this->admin = User::factory()->administrador()->create(['nombre_completo' => 'Laura Admin']);
        $this->conSesionUnica($this->admin);
    }

    #[Test]
    public function eliminar_guarda_quien_y_cuando_y_la_papelera_lo_lista(): void
    {
        $servicio = Servicio::factory()->create(['nombre' => 'Citas', 'codigo' => 'AC']);
        $caja = Caja::factory()->create(['numero_caja' => 7]);

        $this->delete("/admin/servicios/{$servicio->id}")->assertSessionHasNoErrors();
        $this->delete("/admin/cajas/{$caja->id}")->assertSessionHasNoErrors();

        $this->assertSoftDeleted($servicio);
        $eliminado = Servicio::withTrashed()->findOrFail($servicio->id);
        $this->assertSame($this->admin->id, $eliminado->eliminado_por);
        $this->assertSame('2026-12-11 09:00:00', (string) $eliminado->deleted_at);
        $this->assertNull(Servicio::query()->find($servicio->id), 'Las consultas normales ya no lo ven.');

        $this->get('/admin/papelera')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Admin/Papelera/Index')
            ->has('servicios', 1)
            ->where('servicios.0.nombre', 'Citas')
            ->where('servicios.0.detalle', 'Código AC')
            ->where('servicios.0.eliminado_por', 'Laura Admin')
            ->where('cajas.0.nombre', 'Caja 7')
            ->has('usuarios', 0)
            ->where('totalTurnos', 0));

        $this->post("/admin/papelera/servicios/{$servicio->id}/restaurar")
            ->assertRedirect()
            ->assertInertiaFlash('exito', 'Servicio «Citas» restaurado.');
        $servicio->refresh();
        $this->assertNull($servicio->deleted_at);
        $this->assertNull($servicio->eliminado_por);
    }

    #[Test]
    public function un_usuario_eliminado_suelta_su_caja_su_actividad_y_su_sesion_y_se_puede_restaurar(): void
    {
        $ana = User::factory()->asesor()->create(['nombre_usuario' => 'ana']);
        $caja = Caja::factory()->create(['asesor_activo_id' => $ana->id, 'session_id' => 'sesion-ana', 'fecha_asignacion' => now()]);
        $actividad = SesionNoPresencial::query()->create(['user_id' => $ana->id, 'actividad' => 'Llamadas', 'inicio' => now()->subMinutes(10)]);
        DB::table('sessions')->insert(['id' => 'sesion-ana', 'user_id' => $ana->id, 'payload' => '', 'last_activity' => time()]);

        $this->delete("/admin/usuarios/{$ana->id}")->assertSessionHasNoErrors();

        $this->assertSoftDeleted($ana);
        $this->assertNull($caja->refresh()->asesor_activo_id);
        $this->assertSame(600, $actividad->refresh()->duracion_segundos, 'Su actividad se cierra y se conserva.');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $ana->id)->count());

        // Su nombre de usuario sigue ocupado: se restaura en lugar de crear otro igual.
        $this->post('/admin/usuarios', ['nombre_completo' => 'Otra Ana', 'nombre_usuario' => 'ana', 'rol' => 'Asesor', 'password' => 'clave-segura-1', 'password_confirmation' => 'clave-segura-1'])
            ->assertSessionHasErrors(['nombre_usuario' => 'Ya existe un registro con ese usuario en la Papelera. Restáurelo en lugar de crear otro.']);

        $this->post("/admin/papelera/usuarios/{$ana->id}/restaurar")->assertSessionHasNoErrors();
        $this->assertNotSoftDeleted($ana);
        $this->post('/logout');
        $this->post('/login', ['nombre_usuario' => 'ana', 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($ana->refresh());
    }

    #[Test]
    public function lo_eliminado_no_se_puede_elegir_pero_los_reportes_siguen_con_su_nombre(): void
    {
        $citas = Servicio::factory()->create(['nombre' => 'Citas']);
        $ana = User::factory()->asesor()->create(['nombre_completo' => 'Ana Ruiz']);
        Turno::factory()->create(['servicio_id' => $citas->id, 'numero' => 1, 'estado' => EstadoTurno::Atendido, 'asesor_id' => $ana->id, 'fecha_llamado' => now(), 'fecha_atencion' => now(), 'fecha_finalizacion' => now()->addMinutes(5), 'duracion_atencion' => 300]);

        $ana->delete();
        $citas->delete();

        $this->post('/kiosko/turnos', ['servicio_id' => $citas->id])->assertSessionHasErrors('servicio_id');
        $this->get('/admin/reportes?desde=2026-12-11&hasta=2026-12-11')->assertInertia(fn (Assert $p) => $p
            ->where('metricas.por_asesor.0.nombre', 'Ana Ruiz')
            ->where('metricas.por_servicio.0.nombre', 'Citas'));
    }

    #[Test]
    public function un_subservicio_espera_a_que_se_restaure_su_padre(): void
    {
        $padre = Servicio::factory()->create(['nombre' => 'Laboratorio']);
        $sub = Servicio::factory()->subservicioDe($padre)->create();
        $this->delete("/admin/servicios/{$sub->id}");
        $this->delete("/admin/servicios/{$padre->id}");

        $this->post("/admin/papelera/servicios/{$sub->id}/restaurar")
            ->assertSessionHasErrors(['servicio_padre_eliminado' => 'Restaure primero el servicio «Laboratorio», del que depende.']);
        $this->post("/admin/papelera/servicios/{$padre->id}/restaurar")->assertSessionHasNoErrors();
        $this->post("/admin/papelera/servicios/{$sub->id}/restaurar")->assertSessionHasNoErrors();
        $this->assertSame(2, Servicio::query()->count());
    }

    #[Test]
    public function la_multimedia_conserva_su_archivo_y_vuelve_a_la_tv(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('multimedia/a.png', 'png');
        $foto = Multimedia::query()->create(['nombre' => 'Lavado de manos', 'archivo' => 'multimedia/a.png', 'tipo' => TipoMultimedia::Imagen, 'mime' => 'image/png', 'orden' => 1, 'duracion' => 8, 'activo' => true, 'tamano' => 3]);

        $this->delete("/admin/tv/multimedia/{$foto->id}");
        $this->getJson('/tv/estado')->assertJsonCount(0, 'data.pantalla.multimedia');
        Storage::disk('local')->assertExists('multimedia/a.png');

        $this->post("/admin/papelera/multimedia/{$foto->id}/restaurar")->assertInertiaFlash('exito', '«Lavado de manos» restaurado en la TV.');
        $this->getJson('/tv/estado')->assertJsonCount(1, 'data.pantalla.multimedia');

        $foto->delete();
        Storage::disk('local')->delete('multimedia/a.png');
        $this->post("/admin/papelera/multimedia/{$foto->id}/restaurar")->assertSessionHasErrors('multimedia_sin_archivo');
    }

    #[Test]
    public function el_reinicio_manda_los_turnos_a_la_papelera_y_se_devuelven_si_su_numero_esta_libre(): void
    {
        $citas = Servicio::factory()->create(['codigo' => 'AC']);
        $llamado = Turno::factory()->create(['servicio_id' => $citas->id, 'numero' => 1, 'estado' => EstadoTurno::Llamado, 'fecha_llamado' => now()]);
        $pendiente = Turno::factory()->create(['servicio_id' => $citas->id, 'numero' => 2]);
        $ayer = Turno::factory()->create(['servicio_id' => $citas->id, 'numero' => 5, 'fecha_operacion' => '2026-12-10', 'fecha_creacion' => Carbon::parse('2026-12-10 10:00')]);
        $ayer->delete();
        $this->travel(1)->minutes();

        $this->post('/admin/turnos/reiniciar', ['alcance' => 'todos', 'confirmacion' => 'REINICIAR'])->assertSessionHasNoErrors();
        $this->assertSoftDeleted($llamado);
        $this->assertSame($this->admin->id, Turno::withTrashed()->find($llamado->id)?->eliminado_por);
        $this->assertSame(2, TurnoHistorial::query()->where('tipo_backup', TipoRegistro::Eliminacion)->count() - 1, 'El historial registra cada eliminación (más la de ayer).');

        // La numeración vuelve a empezar: el 1 se emite de nuevo y el turno viejo ya no cabe.
        $nuevo = app(EmitirTurno::class)($citas);
        $this->assertSame(1, $nuevo->numero);
        $this->post("/admin/papelera/turnos/{$llamado->id}/restaurar")
            ->assertSessionHasErrors(['turno_numero_ocupado' => 'No se puede restaurar: su número ya se volvió a emitir hoy.']);

        $this->post("/admin/papelera/turnos/{$pendiente->id}/restaurar")->assertInertiaFlash('exito', 'Turno AC-002 devuelto a la cola.');
        $this->assertSame(EstadoTurno::Pendiente, $pendiente->refresh()->estado);
        $this->assertSame([1, 2], Turno::query()->delDia('2026-12-11')->orderBy('numero')->pluck('numero')->all());

        $this->post("/admin/papelera/turnos/{$ayer->id}/restaurar")->assertSessionHasErrors('turno_de_otro_dia');
        $this->get('/admin/papelera')->assertInertia(fn (Assert $p) => $p
            ->where('totalTurnos', 2)
            ->where('turnos.0.restaurable', true)
            ->where('turnos.1.restaurable', false));
    }

    #[Test]
    public function un_turno_llamado_vuelve_pendiente(): void
    {
        $citas = Servicio::factory()->create();
        $caja = Caja::factory()->create();
        $turno = Turno::factory()->create(['servicio_id' => $citas->id, 'numero' => 3, 'estado' => EstadoTurno::Llamado, 'caja_id' => $caja->id, 'fecha_llamado' => now()]);
        $turno->delete();

        $this->post("/admin/papelera/turnos/{$turno->id}/restaurar")->assertSessionHasNoErrors();
        $turno->refresh();
        $this->assertSame(EstadoTurno::Pendiente, $turno->estado);
        $this->assertNull($turno->caja_id);
        $this->assertNull($turno->fecha_llamado);
    }

    #[Test]
    public function solo_el_administrador_entra_a_la_papelera(): void
    {
        $servicio = Servicio::factory()->create();
        $servicio->delete();

        $this->conSesionUnica(User::factory()->asesor()->create());
        $this->get('/admin/papelera')->assertForbidden();
        $this->post("/admin/papelera/servicios/{$servicio->id}/restaurar")->assertForbidden();
        $this->assertSoftDeleted($servicio);
    }
}
