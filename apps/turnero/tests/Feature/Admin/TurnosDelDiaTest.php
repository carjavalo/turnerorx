<?php

namespace Tests\Feature\Admin;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Actions\EmitirTurno;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\TipoRegistro;
use App\Modules\Queue\Models\Turno;
use App\Modules\Queue\Models\TurnoHistorial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * Turnos de hoy y reinicio de emergencia (F4-A02).
 */
class TurnosDelDiaTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private Servicio $citas;

    private Servicio $pagos;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-11 09:00'));
        $this->citas = Servicio::factory()->create(['codigo' => 'AC', 'nombre' => 'Citas']);
        $this->pagos = Servicio::factory()->create(['codigo' => 'PG', 'nombre' => 'Pagos']);
        $asesor = User::factory()->asesor()->create(['nombre_completo' => 'Ana']);

        $t = fn (Servicio $s, int $n, array $extra = []) => Turno::factory()->create(['servicio_id' => $s->id, 'numero' => $n, ...$extra]);
        $t($this->citas, 1, ['estado' => EstadoTurno::Atendido, 'asesor_id' => $asesor->id, 'fecha_llamado' => now()]);
        $t($this->citas, 2, ['estado' => EstadoTurno::Llamado, 'fecha_llamado' => now()]);
        $t($this->citas, 3);
        $t($this->citas, 4, ['estado' => EstadoTurno::Aplazado]);
        $t($this->pagos, 1, ['prioridad' => 5]);
        // De ayer: ni se lista ni se borra.
        $t($this->citas, 9, ['fecha_operacion' => '2026-12-10', 'fecha_creacion' => Carbon::parse('2026-12-10 10:00')]);

        $this->admin = User::factory()->administrador()->create();
        $this->conSesionUnica($this->admin);
    }

    #[Test]
    public function lista_los_turnos_de_hoy_con_filtros_y_conteos(): void
    {
        $this->get('/admin/turnos')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Admin/Turnos/Index')
            ->has('turnos.data', 5)
            ->where('turnos.total', 5)
            ->where('conteo.pendiente', 2)
            ->where('conteo.aplazado', 1)
            ->where('reinicio.pendientes', 3)
            ->where('reinicio.todos', 5)
            ->has('servicios', 2));

        $this->get('/admin/turnos?estado=atendido')->assertInertia(fn (Assert $p) => $p
            ->has('turnos.data', 1)
            ->where('turnos.data.0.codigo', 'AC-001')
            ->where('turnos.data.0.asesor', 'Ana'));

        $this->get("/admin/turnos?servicio={$this->pagos->id}")->assertInertia(fn (Assert $p) => $p
            ->has('turnos.data', 1)
            ->where('turnos.data.0.prioritario', true));

        $this->get('/admin/turnos?buscar=ac-3')->assertInertia(fn (Assert $p) => $p->has('turnos.data', 1)->where('turnos.data.0.codigo', 'AC-003'));
        $this->get('/admin/turnos?estado=otro')->assertSessionHasErrors('estado');
    }

    #[Test]
    public function el_reinicio_de_pendientes_borra_solo_los_que_esperan_y_deja_historial(): void
    {
        $this->post('/admin/turnos/reiniciar', ['alcance' => 'pendientes', 'confirmacion' => 'REINICIAR'])
            ->assertRedirect('/admin/turnos')
            ->assertInertiaFlash('exito', 'Se borraron 3 turnos. Quedan en la Papelera y en el historial.');

        $this->assertSame(['atendido', 'llamado'], Turno::query()->delDia('2026-12-11')->orderBy('numero')->pluck('estado')->map->value->all());
        $this->assertSame(1, Turno::query()->delDia('2026-12-10')->count());

        $borrados = TurnoHistorial::query()->where('tipo_backup', TipoRegistro::Eliminacion)->get();
        $this->assertCount(3, $borrados);
        $this->assertSame(['alcance' => 'pendientes', 'administrador_id' => $this->admin->id], $borrados->first()?->datos_adicionales['reinicio'] ?? null);

        // La numeración sigue después del último que quedó.
        $this->assertSame(3, app(EmitirTurno::class)($this->citas)->numero);
    }

    #[Test]
    public function el_reinicio_por_servicio_o_total_y_su_confirmacion(): void
    {
        $this->post('/admin/turnos/reiniciar', ['alcance' => 'todos', 'confirmacion' => 'si'])->assertSessionHasErrors('confirmacion');
        $this->post('/admin/turnos/reiniciar', ['alcance' => 'servicio', 'confirmacion' => 'REINICIAR'])->assertSessionHasErrors('servicio_id');
        $this->assertSame(6, Turno::query()->count());

        $this->post('/admin/turnos/reiniciar', ['alcance' => 'servicio', 'servicio_id' => $this->pagos->id, 'confirmacion' => 'REINICIAR'])
            ->assertInertiaFlash('exito', 'Se borró 1 turno. Queda en la Papelera y en el historial.');
        $this->assertSame(0, Turno::query()->where('servicio_id', $this->pagos->id)->count());

        $this->post('/admin/turnos/reiniciar', ['alcance' => 'todos', 'confirmacion' => 'REINICIAR']);
        $this->assertSame(0, Turno::query()->delDia('2026-12-11')->count());
        $this->assertSame(1, app(EmitirTurno::class)($this->citas)->numero, 'Sin turnos de hoy, la numeración vuelve a empezar.');
    }

    #[Test]
    public function solo_el_administrador(): void
    {
        $this->conSesionUnica(User::factory()->asesor()->create());
        $this->get('/admin/turnos')->assertForbidden();
        $this->post('/admin/turnos/reiniciar', ['alcance' => 'todos', 'confirmacion' => 'REINICIAR'])->assertForbidden();
        $this->assertSame(6, Turno::query()->count());
    }
}
