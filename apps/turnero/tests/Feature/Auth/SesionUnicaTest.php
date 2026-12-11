<?php

namespace Tests\Feature\Auth;

use App\Modules\Auth\Models\User;
use Illuminate\Auth\Events\CurrentDeviceLogout;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * Casos base de F0-04 (ARCHITECTURE §5.2): sesión única y expiración a los 15 minutos,
 * renovada solo por acciones humanas.
 */
class SesionUnicaTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'auth', 'sesion.unica:polling'])->get('/_prueba/estado', fn () => ['ok' => true]);
        Route::middleware(['web', 'auth', 'sesion.unica'])->get('/_prueba/accion', fn () => 'ok');
    }

    #[Test]
    public function no_se_puede_entrar_si_la_cuenta_esta_activa_en_otro_equipo(): void
    {
        $user = User::factory()->create(['nombre_usuario' => 'asesor1', 'password' => 'clave-segura']);
        $user->forceFill(['session_id' => str_repeat('b', 40), 'last_activity' => now()])->save();

        $this->post('/login', ['nombre_usuario' => 'asesor1', 'password' => 'clave-segura'])
            ->assertSessionHasErrors('session_active');

        $this->postJson('/login', ['nombre_usuario' => 'asesor1', 'password' => 'clave-segura'])
            ->assertStatus(409)
            ->assertJson(['success' => false, 'code' => 'session_active']);

        $this->assertGuest();
        $this->assertSame(str_repeat('b', 40), $user->fresh()?->session_id);
    }

    #[Test]
    public function tras_quince_minutos_sin_actividad_otro_equipo_si_puede_entrar(): void
    {
        $user = User::factory()->create(['nombre_usuario' => 'asesor1', 'password' => 'clave-segura']);
        $user->forceFill(['session_id' => str_repeat('b', 40), 'last_activity' => now()])->save();

        $this->travel(15)->minutes();
        $this->travel(1)->seconds();

        $this->post('/login', ['nombre_usuario' => 'asesor1', 'password' => 'clave-segura'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('inicio'));

        $this->assertNotSame(str_repeat('b', 40), $user->fresh()?->session_id);
    }

    #[Test]
    public function la_sesion_reemplazada_se_cierra_en_su_siguiente_peticion(): void
    {
        $user = User::factory()->asesor()->create();
        $this->conSesionUnica($user);

        // La cuenta se abre en otro equipo (o un administrador cierra la sesión).
        $user->forceFill(['session_id' => str_repeat('c', 40)])->save();

        $this->getJson('/_prueba/estado')
            ->assertStatus(401)
            ->assertJson(['success' => false, 'code' => 'session_replaced']);

        $this->assertGuest();
        $this->assertSame(str_repeat('c', 40), $user->fresh()?->session_id, 'No debe borrar la sesión del otro equipo.');
    }

    #[Test]
    public function cerrar_la_sesion_reemplazada_no_emite_logout_para_no_liberar_la_caja_de_la_nueva(): void
    {
        Event::fake([Logout::class, CurrentDeviceLogout::class]);
        $user = User::factory()->asesor()->create();
        $this->conSesionUnica($user);
        $user->forceFill(['session_id' => str_repeat('c', 40)])->save();

        $this->getJson('/_prueba/estado')->assertStatus(401);

        Event::assertNotDispatched(Logout::class);
        Event::assertDispatched(CurrentDeviceLogout::class);
    }

    #[Test]
    public function la_expiracion_por_inactividad_si_emite_logout(): void
    {
        Event::fake([Logout::class]);
        $user = User::factory()->asesor()->create();
        $this->conSesionUnica($user);

        $this->travel(16)->minutes();
        $this->getJson('/_prueba/estado')->assertStatus(401);

        Event::assertDispatched(Logout::class);
    }

    #[Test]
    public function un_tiempo_limite_vacio_en_el_entorno_no_expira_todo_al_instante(): void
    {
        putenv('TURNERO_SESSION_TIMEOUT=');
        $_ENV['TURNERO_SESSION_TIMEOUT'] = $_SERVER['TURNERO_SESSION_TIMEOUT'] = '';

        try {
            $config = require config_path('turnero.php');
        } finally {
            putenv('TURNERO_SESSION_TIMEOUT');
            unset($_ENV['TURNERO_SESSION_TIMEOUT'], $_SERVER['TURNERO_SESSION_TIMEOUT']);
        }

        $this->assertSame(1, $config['timeouts']['session_minutes']);
    }

    #[Test]
    public function en_una_pagina_la_sesion_reemplazada_vuelve_al_login_con_aviso(): void
    {
        $user = User::factory()->asesor()->create();
        $this->conSesionUnica($user);
        $user->forceFill(['session_id' => str_repeat('c', 40)])->save();

        $this->get('/_prueba/accion')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');
    }

    #[Test]
    public function la_inactividad_de_quince_minutos_cierra_la_sesion_y_la_libera(): void
    {
        $user = User::factory()->asesor()->create();
        $this->conSesionUnica($user);

        $this->travel(16)->minutes();

        $this->getJson('/_prueba/estado')
            ->assertStatus(401)
            ->assertJson(['code' => 'session_timeout']);

        $this->assertGuest();
        $this->assertNull($user->fresh()?->session_id);
    }

    #[Test]
    public function el_polling_no_renueva_la_actividad(): void
    {
        $user = User::factory()->asesor()->create();
        $this->conSesionUnica($user);

        $this->travel(10)->minutes();
        $this->getJson('/_prueba/estado')->assertOk();

        $this->travel(6)->minutes();
        $this->getJson('/_prueba/estado')->assertStatus(401)->assertJson(['code' => 'session_timeout']);
    }

    #[Test]
    public function una_accion_humana_si_renueva_la_actividad(): void
    {
        $user = User::factory()->asesor()->create();
        $this->conSesionUnica($user);

        $this->travel(10)->minutes();
        $this->get('/_prueba/accion')->assertOk();

        $this->travel(6)->minutes();
        $this->getJson('/_prueba/estado')->assertOk();
    }

    #[Test]
    public function el_tiempo_limite_se_configura_por_sede(): void
    {
        config(['turnero.timeouts.session_minutes' => 30]);
        $user = User::factory()->asesor()->create();
        $this->conSesionUnica($user);

        $this->travel(20)->minutes();

        $this->getJson('/_prueba/estado')->assertOk();
    }
}
