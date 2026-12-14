<?php

namespace Tests\Feature\Admin;

use App\Modules\Auth\Models\User;
use App\Modules\Support\Enums\EstadoSolicitud;
use App\Modules\Support\Models\SolicitudSoporte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * Soporte persistido en base de datos (F4-A03).
 */
class SoporteTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    #[Test]
    public function registra_la_solicitud_con_su_autor_y_la_lista(): void
    {
        $admin = User::factory()->administrador()->create(['nombre_completo' => 'Ada Admin']);
        $this->conSesionUnica($admin);

        $this->post('/admin/soporte', [
            'tipo' => 'error',
            'prioridad' => 'alta',
            'asunto' => 'La TV no suena',
            'descripcion' => 'Desde esta mañana no se oye el llamado.',
            'pasos_reproducir' => 'Llamar un turno',
        ], ['User-Agent' => 'Navegador de prueba'])->assertRedirect()->assertInertiaFlash('exito');

        $s = SolicitudSoporte::query()->sole();
        $this->assertSame($admin->id, $s->user_id);
        $this->assertSame(EstadoSolicitud::Abierta, $s->estado);
        $this->assertSame('Navegador de prueba', $s->user_agent);

        $this->get('/admin/soporte')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Admin/Soporte/Index')
            ->has('solicitudes', 1)
            ->where('solicitudes.0.asunto', 'La TV no suena')
            ->where('solicitudes.0.autor', 'Ada Admin')
            ->where('abiertas', 1));

        $this->post('/admin/soporte', ['tipo' => 'queja', 'prioridad' => 'media', 'asunto' => '', 'descripcion' => str_repeat('x', 2001)])
            ->assertSessionHasErrors(['tipo', 'asunto', 'descripcion']);
    }

    #[Test]
    public function el_seguimiento_marca_la_fecha_de_resolucion_y_la_conserva(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 10:00'));
        $admin = User::factory()->administrador()->create();
        $this->conSesionUnica($admin);
        $s = SolicitudSoporte::query()->create(['tipo' => 'mejora', 'prioridad' => 'baja', 'asunto' => 'Más grande', 'descripcion' => 'La letra', 'estado' => 'abierta']);

        $this->put("/admin/soporte/{$s->id}", ['estado' => 'resuelta', 'respuesta' => 'Listo'])->assertInertiaFlash('exito');
        $this->assertSame('2026-12-11 10:00:00', $s->refresh()->resuelta_en?->toDateTimeString());

        $this->travel(2)->hours();
        $this->conSesionUnica($admin)->put("/admin/soporte/{$s->id}", ['estado' => 'resuelta', 'respuesta' => 'Listo, corregido']);
        $this->assertSame('Listo, corregido', $s->refresh()->respuesta);
        $this->assertSame('2026-12-11 10:00:00', $s->refresh()->resuelta_en?->toDateTimeString());

        $this->put("/admin/soporte/{$s->id}", ['estado' => 'en_proceso']);
        $this->assertNull($s->refresh()->resuelta_en);
        $this->assertNull($s->refresh()->respuesta);
    }

    #[Test]
    public function borrar_al_autor_no_borra_la_solicitud_y_el_asesor_no_entra(): void
    {
        $autor = User::factory()->administrador()->create();
        $s = SolicitudSoporte::query()->create(['user_id' => $autor->id, 'tipo' => 'otro', 'prioridad' => 'media', 'asunto' => 'A', 'descripcion' => 'B']);
        $autor->delete();
        // Borrado lógico: la solicitud sigue diciendo quién la hizo.
        $this->assertSoftDeleted($autor);
        $this->assertSame($autor->id, $s->refresh()->user_id);
        $this->assertSame($autor->nombre_completo, $s->autor?->nombre_completo);

        $this->conSesionUnica(User::factory()->asesor()->create());
        $this->get('/admin/soporte')->assertForbidden();
        $this->post('/admin/soporte', ['tipo' => 'otro', 'prioridad' => 'media', 'asunto' => 'A', 'descripcion' => 'B'])->assertForbidden();
    }
}
