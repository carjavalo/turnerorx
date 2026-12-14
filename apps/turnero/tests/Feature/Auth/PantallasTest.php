<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Navigation\NavegacionPorRol;
use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RutaLaravel;
use Illuminate\Routing\RouteCollection;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\Concerns\StrictRequestForgery;
use Tests\TestCase;

/**
 * F2-02 (layouts y navegación por rol) y F2-03 (pantalla de login) vistos como Inertia.
 */
class PantallasTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    /** Cabeceras de una visita de Inertia (XHR con X-Inertia). */
    private const INERTIA = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];

    /**
     * @return array<string, string>
     */
    private function cabecerasInertia(): array
    {
        $version = app(HandleInertiaRequests::class)->version(request());

        return [...self::INERTIA, 'X-Inertia-Version' => (string) $version];
    }

    #[Test]
    public function el_login_es_una_pagina_inertia_sin_usuario(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->where('auth.usuario', null)
            ->where('navegacion', [])
            ->where('aviso', null));
    }

    #[Test]
    public function un_login_desde_inertia_redirige_y_no_responde_json(): void
    {
        User::factory()->asesor()->create(['nombre_usuario' => 'ana', 'password' => 'clave-segura']);

        $this->withHeaders(self::INERTIA)
            ->post('/login', ['nombre_usuario' => 'ana', 'password' => 'clave-segura'])
            ->assertRedirect(route('inicio'));

        $this->assertAuthenticated();
    }

    #[Test]
    public function credenciales_erradas_desde_inertia_vuelven_al_formulario_con_el_error(): void
    {
        User::factory()->asesor()->create(['nombre_usuario' => 'ana', 'password' => 'clave-segura']);

        $this->withHeaders(self::INERTIA)
            ->from('/login')
            ->post('/login', ['nombre_usuario' => 'ana', 'password' => 'otra'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['nombre_usuario' => 'Usuario o contraseña incorrectos.']);
    }

    #[Test]
    public function una_cuenta_abierta_en_otro_equipo_muestra_session_active_en_el_formulario(): void
    {
        User::factory()->asesor()->create([
            'nombre_usuario' => 'ana',
            'password' => 'clave-segura',
            'session_id' => str_repeat('x', 40),
            'last_activity' => now(),
        ]);

        $this->withHeaders(self::INERTIA)
            ->from('/login')
            ->post('/login', ['nombre_usuario' => 'ana', 'password' => 'clave-segura'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('session_active');

        $this->assertGuest();
    }

    #[Test]
    public function el_administrador_ve_su_layout_con_el_menu_de_su_rol(): void
    {
        $admin = User::factory()->administrador()->create(['nombre_completo' => 'Laura Gómez']);

        $this->conSesionUnica($admin)->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Inicio')
            ->where('auth.usuario.nombre_completo', 'Laura Gómez')
            ->where('auth.usuario.rol', 'Administrador')
            ->missing('auth.usuario.password')
            ->has('navegacion', 12)
            ->where('navegacion.5.titulo', 'Pantalla TV')
            ->where('navegacion.8.titulo', 'No presencial')
            ->where('navegacion.0.titulo', 'Panel')
            ->where('navegacion.0.activo', true)
            ->where('navegacion.1.titulo', 'Turnos de hoy')
            ->where('navegacion.1.activo', false));
    }

    #[Test]
    public function el_asesor_ve_su_estacion_y_solo_su_menu(): void
    {
        $this->conSesionUnica(User::factory()->asesor()->create())
            ->get('/asesor')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Asesor/Inicio')
                ->where('auth.usuario.rol', 'Asesor')
                ->has('navegacion', 3)
                ->where('navegacion.0.titulo', 'Estación')
                ->where('navegacion.1.titulo', 'Historial')
                ->where('navegacion.2.titulo', 'No presencial'));
    }

    #[Test]
    public function el_menu_incluye_una_seccion_en_cuanto_su_ruta_existe(): void
    {
        $todas = (new NavegacionPorRol)->para(Rol::Administrador, Request::create('/admin'));
        $this->assertSame(['Panel', 'Turnos de hoy', 'Servicios', 'Cajas', 'Usuarios', 'Pantalla TV', 'Voz', 'Papelera', 'No presencial', 'Reportes', 'Sesiones', 'Soporte'], array_column($todas, 'titulo'));

        // Con solo la ruta del panel registrada, el menú solo trae el panel.
        $rutas = new RouteCollection;
        $rutas->add((new RutaLaravel(['GET'], '/admin', fn () => 'ok'))->name('admin.inicio'));
        app('router')->setRoutes($rutas);

        $this->assertSame(['Panel'], array_column((new NavegacionPorRol)->para(Rol::Administrador, Request::create('/admin')), 'titulo'));
    }

    #[Test]
    public function una_visita_inertia_con_sesion_vencida_vuelve_al_login_con_aviso(): void
    {
        $this->conSesionUnica(User::factory()->asesor()->create());
        $this->travel(16)->minutes();

        $this->withHeaders($this->cabecerasInertia())
            ->get('/asesor')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Su sesión expiró por inactividad.');
    }

    #[Test]
    public function un_formulario_inertia_con_token_vencido_vuelve_con_aviso(): void
    {
        $this->app->bind(PreventRequestForgery::class, StrictRequestForgery::class);

        $this->withHeaders($this->cabecerasInertia())
            ->from('/login')
            ->post('/login', ['nombre_usuario' => 'ana', 'password' => 'x'])
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'La página estuvo abierta mucho tiempo. Intente de nuevo.');
    }

    #[Test]
    public function un_rol_sin_permiso_ve_la_pagina_de_error_403(): void
    {
        $this->conSesionUnica(User::factory()->asesor()->create())
            ->get('/admin')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('estado', 403)
                ->where('auth.usuario.rol', 'Asesor'));
    }

    #[Test]
    public function una_ruta_inexistente_ve_la_pagina_de_error_404_y_la_api_sigue_en_json(): void
    {
        $this->get('/no-existe')->assertNotFound()->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('estado', 404));

        $this->getJson('/no-existe')->assertNotFound()->assertJson(['success' => false, 'code' => 'not_found']);
    }
}
