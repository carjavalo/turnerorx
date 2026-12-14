<?php

namespace Tests\Feature\Admin;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\NonPresencial\Models\SesionNoPresencial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * Sesiones abiertas (F4-A01).
 */
class SesionesTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->administrador()->create(['nombre_completo' => 'Ada Admin']);
    }

    private function conectado(User $u, string $sesion, int $minutosSinActividad = 0): User
    {
        $u->forceFill(['session_id' => $sesion, 'session_start' => now()->subHour(), 'last_activity' => now()->subMinutes($minutosSinActividad), 'last_ip' => '10.0.0.9'])->save();

        return $u;
    }

    #[Test]
    public function lista_las_sesiones_con_caja_actividad_y_vencidas(): void
    {
        $ana = $this->conectado(User::factory()->asesor()->create(['nombre_completo' => 'Ana']), 'sesion-ana');
        Caja::factory()->create(['numero_caja' => 2, 'asesor_activo_id' => $ana->id, 'session_id' => 'sesion-ana', 'fecha_asignacion' => now()]);
        $beto = $this->conectado(User::factory()->asesor()->create(['nombre_completo' => 'Beto']), 'sesion-beto', 40);
        SesionNoPresencial::query()->create(['user_id' => $beto->id, 'actividad' => 'Llamadas', 'inicio' => now()]);
        User::factory()->asesor()->create(['nombre_completo' => 'Sin sesión']);

        $this->conSesionUnica($this->admin)->get('/admin/sesiones')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Admin/Sesiones/Index')
            ->has('sesiones', 3)
            ->where('sesiones.0.nombre', 'Ada Admin')
            ->where('sesiones.0.propia', true)
            ->where('sesiones.1.nombre', 'Ana')
            ->where('sesiones.1.caja', 'Caja 2')
            ->where('sesiones.1.vencida', false)
            ->where('sesiones.2.nombre', 'Beto')
            ->where('sesiones.2.vencida', true)
            ->where('sesiones.2.no_presencial', 'Llamadas')
            ->where('timeoutMinutos', 15));
    }

    #[Test]
    public function cerrar_una_sesion_suelta_la_caja_y_el_no_presencial_y_saca_al_usuario(): void
    {
        $ana = $this->conectado(User::factory()->asesor()->create(['nombre_completo' => 'Ana']), 'sesion-ana');
        $caja = Caja::factory()->create(['asesor_activo_id' => $ana->id, 'session_id' => 'sesion-ana', 'fecha_asignacion' => now()]);
        $np = SesionNoPresencial::query()->create(['user_id' => $ana->id, 'actividad' => 'Correo', 'inicio' => now()->subMinutes(5)]);

        $this->conSesionUnica($this->admin)->delete("/admin/sesiones/{$ana->id}")->assertRedirect()
            ->assertInertiaFlash('exito', 'Se cerró la sesión de Ana.');

        $this->assertNull($ana->fresh()?->session_id);
        $this->assertNull($caja->fresh()?->asesor_activo_id);
        $this->assertNotNull($np->fresh()?->fin);

        // El equipo de Ana sale en su siguiente petición.
        $this->actingAs($ana)->conCookieDeSesion('sesion-ana')->getJson('/asesor/estado')->assertUnauthorized()->assertJsonPath('code', 'session_replaced');
    }

    #[Test]
    public function no_cierra_la_propia_ni_deja_entrar_a_un_asesor(): void
    {
        $this->conSesionUnica($this->admin)->delete("/admin/sesiones/{$this->admin->id}")->assertRedirect()
            ->assertSessionHasErrors(['sesion_propia' => 'Su propia sesión se cierra con «Cerrar sesión».']);
        $this->assertNotNull($this->admin->fresh()?->session_id);

        $this->conSesionUnica(User::factory()->asesor()->create())->get('/admin/sesiones')->assertForbidden();
    }

    #[Test]
    public function limpia_las_vencidas_o_cierra_todas_menos_la_propia(): void
    {
        $vigente = $this->conectado(User::factory()->asesor()->create(), 'a');
        $vencida = $this->conectado(User::factory()->asesor()->create(), 'b', 30);

        $this->conSesionUnica($this->admin)->post('/admin/sesiones/cerrar', ['alcance' => 'vencidas'])->assertRedirect()
            ->assertInertiaFlash('exito', 'Se cerró 1 sesión.');
        $this->assertNotNull($vigente->fresh()?->session_id);
        $this->assertNull($vencida->fresh()?->session_id);

        $this->post('/admin/sesiones/cerrar', ['alcance' => 'todas'])->assertRedirect();
        $this->assertNull($vigente->fresh()->session_id);
        $this->assertNotNull($this->admin->fresh()?->session_id);

        $this->post('/admin/sesiones/cerrar', ['alcance' => 'otra'])->assertSessionHasErrors('alcance');
    }
}
